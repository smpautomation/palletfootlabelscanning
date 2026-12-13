<?php

namespace App\Support;

/** The pass / mismatch decision, kept free of the framework so it can be tested alone. */
class ScanRules
{
    public const ACCEPT = 'accept';
    public const MISMATCH = 'mismatch';
    public const UNREGISTERED = 'unregistered';
    public const ID_BARCODE = 'id_barcode';

    public const STEPS = ['Box barcode label', 'Pallet foot label', 'Shipping label'];

    /**
     * @param int    $step       0 = box label, 1 = pallet foot, 2 = shipping label
     * @param string $value      whole scanned text, already trimmed
     * @param string $expected   FG code of the model at this position in the operator's list
     * @param bool   $registered whether the value is a registered FG code
     */
    public static function judge(int $step, string $value, string $expected, bool $registered): string
    {
        if (preg_match('/^0[01];/', $value)) {
            return self::ID_BARCODE;
        }
        // The first label must at least be a known FG code, otherwise it is simply refused.
        if ($step === 0 && ! $registered) {
            return self::UNREGISTERED;
        }

        return $value === $expected ? self::ACCEPT : self::MISMATCH;
    }

    /** Parse "00;ID;Name" or "01;ID;Name". Returns null when the text is not an ID barcode. */
    public static function parseId(string $raw): ?array
    {
        $parts = explode(';', trim($raw), 3);
        if (count($parts) !== 3 || ! in_array($parts[0], ['00', '01'], true) || trim($parts[1]) === '') {
            return null;
        }

        return ['type' => $parts[0], 'id_no' => trim($parts[1]), 'name' => trim($parts[2])];
    }
}
