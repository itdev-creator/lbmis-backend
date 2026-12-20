<?php

namespace App\Services\Sales;

use App\Enums\SalesOrderStatus;
use App\Models\SalesCompany;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\Openings\OpeningWorkflow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The TR form's life: Sales fills it in (draft), submits it (it gets its TR no.), the sales
 * manager approves it or sends it back, and the customer's confirmation is recorded.
 *
 * Money is worked out in sen (whole numbers) so totals never drift.
 */
class SalesOrders
{
    public function __construct(private OpeningWorkflow $openings) {}

    /**
     * Creates or updates a draft with its items. Rows with no quantity are dropped.
     *
     * @param  array<string, mixed>  $data  form fields, already validated
     * @param  list<array{description: string, model?: string|null, details?: string|null, quantity: int|string, unit_price: string|int|float}>  $items
     */
    public function saveDraft(?SalesOrder $order, array $data, array $items, User $by): SalesOrder
    {
        if ($order !== null && ! $order->isEditable()) {
            throw new SalesOrderException(__('Only a draft can be changed.'));
        }

        $rows = [];
        foreach ($items as $item) {
            $quantity = (int) $item['quantity'];
            $description = trim($item['description']);
            if ($quantity <= 0 || $description === '') {
                continue;
            }

            $unitSen = self::toSen($item['unit_price']);
            $rows[] = [
                'sort' => count($rows) + 1,
                'description' => $description,
                'model' => isset($item['model']) && trim((string) $item['model']) !== '' ? trim((string) $item['model']) : null,
                'details' => isset($item['details']) && trim((string) $item['details']) !== '' ? trim((string) $item['details']) : null,
                'quantity' => $quantity,
                'unit_price' => self::fromSen($unitSen),
                'total' => self::fromSen($unitSen * $quantity),
            ];
        }

        $totals = self::totals($rows, (float) ($data['sst_rate'] ?? 0));

        return DB::transaction(function () use ($order, $data, $rows, $totals, $by) {
            $order ??= new SalesOrder([
                'status' => SalesOrderStatus::Draft,
                'created_by' => $by->id,
            ]);

            $order->fill($data + $totals);
            $order->save();

            $order->items()->delete();
            $order->items()->createMany($rows);

            return $order;
        });
    }

    /**
     * Gives the form its TR no. (the company's next number) and sends it to the sales manager.
     */
    public function submit(SalesOrder $order, User $by): void
    {
        if (! $order->isEditable()) {
            throw new SalesOrderException(__('This TR form has already been submitted.'));
        }

        if (! $order->items()->exists()) {
            throw new SalesOrderException(__('Add at least one item with a quantity.'));
        }

        DB::transaction(function () use ($order) {
            if ($order->tr_no === null) {
                /** @var SalesCompany $company */
                $company = SalesCompany::query()->whereKey($order->sales_company_id)->lockForUpdate()->firstOrFail();
                $number = $company->next_tr_number;

                // Skip any number already used, e.g. after the starting number was changed.
                while (SalesOrder::query()->where('tr_no', $company->formatTrNo($number))->exists()) {
                    $number++;
                }

                $order->tr_no = $company->formatTrNo($number);
                $company->update(['next_tr_number' => $number + 1]);
            }

            $order->status = SalesOrderStatus::Submitted;
            $order->submitted_at = now();
            $order->return_reason = null;
            $order->save();
        });
    }

    /**
     * The sales manager approves. If the TR is linked to an outlet whose opening is waiting
     * for its TR form, that task is completed with this TR no.
     */
    public function approve(SalesOrder $order, User $by): void
    {
        if ($order->status !== SalesOrderStatus::Submitted) {
            throw new SalesOrderException(__('Only a submitted TR form can be approved.'));
        }

        DB::transaction(function () use ($order, $by) {
            $order->update([
                'status' => SalesOrderStatus::Approved,
                'approved_by' => $by->id,
                'approved_at' => now(),
            ]);

            $this->completeOpeningTask($order, $by);
        });
    }

    /**
     * Back to Sales to correct. It keeps its TR no.
     */
    public function sendBack(SalesOrder $order, string $reason): void
    {
        if ($order->status !== SalesOrderStatus::Submitted) {
            throw new SalesOrderException(__('Only a submitted TR form can be sent back.'));
        }

        $order->update(['status' => SalesOrderStatus::Draft, 'return_reason' => $reason]);
    }

    public function cancel(SalesOrder $order, string $reason): void
    {
        if ($order->status === SalesOrderStatus::Cancelled) {
            throw new SalesOrderException(__('This TR form is already cancelled.'));
        }

        $order->update([
            'status' => SalesOrderStatus::Cancelled,
            'notes' => trim(($order->notes ? $order->notes."\n" : '').__('Cancelled: :reason', ['reason' => $reason])),
        ]);
    }

    /**
     * The customer signed the form.
     */
    public function recordConfirmation(SalesOrder $order, string $name, string $date): void
    {
        if ($order->status !== SalesOrderStatus::Approved) {
            throw new SalesOrderException(__('Approve the TR form first.'));
        }

        $order->update(['confirmed_by_name' => $name, 'confirmed_at' => $date]);
    }

    /**
     * @param  list<UploadedFile>  $files
     * @param  string  $kind  signed_copy | receipt | quotation
     */
    public function attach(SalesOrder $order, array $files, User $by, string $kind = 'signed_copy'): void
    {
        if (! array_key_exists($kind, SalesOrder::FILE_KINDS)) {
            throw new SalesOrderException(__('Unknown file type.'));
        }

        $disk = (string) config('lbmis.documents_disk', 'documents');

        foreach ($files as $file) {
            $path = Storage::disk($disk)->putFile("sales-orders/{$order->id}", $file);
            if ($path === false) {
                throw new SalesOrderException(__('The file could not be saved. Try again.'));
            }

            $order->files()->create([
                'kind' => $kind,
                'disk' => $disk,
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime' => $file->getMimeType(),
                'size' => (int) $file->getSize(),
                'uploaded_by' => $by->id,
            ]);
        }
    }

    /**
     * Completes the W2 "record the TR form" task of the linked outlet's opening, if it is waiting.
     */
    public function completeOpeningTask(SalesOrder $order, User $by): void
    {
        $opening = $order->outlet?->opening;
        if ($opening === null || $order->tr_no === null) {
            return;
        }

        $task = $opening->tasks()->where('code', 'tr-form')->first();
        if ($task === null || ! $task->status->isActive()) {
            return;
        }

        $this->openings->completeFromRecord($task, $by, $order->tr_no, __('Online TR form :no approved.', ['no' => $order->tr_no]));
    }

    /**
     * @param  list<array{total: string}>  $rows
     * @return array{gross_total: string, sst_rate: string, sst_amount: string, grand_total: string}
     */
    public static function totals(array $rows, float $sstRate): array
    {
        $grossSen = 0;
        foreach ($rows as $row) {
            $grossSen += self::toSen($row['total']);
        }

        $sstSen = (int) round($grossSen * $sstRate / 100);

        return [
            'gross_total' => self::fromSen($grossSen),
            'sst_rate' => number_format($sstRate, 2, '.', ''),
            'sst_amount' => self::fromSen($sstSen),
            'grand_total' => self::fromSen($grossSen + $sstSen),
        ];
    }

    public static function toSen(string|int|float|null $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function fromSen(int $sen): string
    {
        return number_format($sen / 100, 2, '.', '');
    }
}
