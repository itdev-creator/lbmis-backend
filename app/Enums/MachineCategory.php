<?php

namespace App\Enums;

enum MachineCategory: string
{
    case Washer = 'washer';
    case WasherDryer = 'washer_dryer';
    case Dryer = 'dryer';
    case TokenChanger = 'token_changer';
    case ChemicalDispenser = 'chemical_dispenser';
    case SmartController = 'smart_controller';
    case Vending = 'vending';
    case MassageChair = 'massage_chair';
    case HelmetMachine = 'helmet_machine';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Washer => 'Washer',
            self::WasherDryer => 'Washer-dryer combo',
            self::Dryer => 'Dryer',
            self::TokenChanger => 'Token changer',
            self::ChemicalDispenser => 'Chemical dispenser',
            self::SmartController => 'Smart controller device',
            self::Vending => 'Vending machine',
            self::MassageChair => 'Massage chair',
            self::HelmetMachine => 'Helmet machine',
            self::Other => 'Other',
        };
    }

    /**
     * Laundry machines are the ones the branding fee is charged on (URS W8).
     */
    public function isLaundryMachine(): bool
    {
        return in_array($this, [self::Washer, self::WasherDryer, self::Dryer], true);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
