<?php

namespace App\Support;

// Optional extras a customer may tick when booking a private package. Each rate row in
// departures.private_rates (service level × group-size range) may price them:
//   {"level":"Economy","min":6,"max":7,"price":"9800.00", ..., "addons":{"thai_guide":"3000.00"}}
// A price is for the whole group and the whole trip. A type missing from a row is not offered at that
// level and group size. A new kind of extra only needs an entry in types().
class TourAddons
{
    public static function types()
    {
        return [
            'thai_guide' => ['label' => 'ไกด์พูดไทย'],
            'thai_driver' => ['label' => 'คนขับรถพูดไทย'],
        ];
    }

    public static function label($type)
    {
        return self::types()[$type]['label'] ?? $type;
    }

    private static function valid_price($value)
    {
        return is_string($value) && preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $value) && (float) $value > 0;
    }

    // The `addons` of a rate row posted from the editor. Blank means not offered. An invalid entry is kept
    // as typed (with an error) so the form shows it again; such a row is never saved.
    public static function parse_rate($raw, &$errors)
    {
        $result = [];
        foreach (self::types() as $type => $info) {
            $value = is_array($raw) && is_string($raw[$type] ?? null) ? trim($raw[$type]) : '';
            if ($value === '') {
                continue;
            }
            if (! self::valid_price($value)) {
                $errors[] = $info['label'].' ต้องเป็นราคามากกว่า 0 ทศนิยมไม่เกิน 2 ตำแหน่ง หรือเว้นว่างถ้าไม่มีให้เลือก';
                $result[$type] = $value;

                continue;
            }
            $result[$type] = number_format((float) $value, 2, '.', '');
        }

        return $result;
    }

    // Prices a stored rate row offers, by type, in types() order.
    public static function prices($rate)
    {
        $result = [];
        foreach (array_keys(self::types()) as $type) {
            $price = is_array($rate) ? ($rate['addons'][$type] ?? null) : null;
            if (self::valid_price($price)) {
                $result[$type] = $price;
            }
        }

        return $result;
    }

    // Types priced in at least one rate of these periods, for the booking form.
    public static function offered_types($departures)
    {
        $found = [];
        foreach ($departures as $dep) {
            foreach (json_decode($dep['private_rates'] ?? '[]', true) ?: [] as $rate) {
                $found += self::prices($rate);
            }
        }

        return array_values(array_filter(array_keys(self::types()), fn ($type) => isset($found[$type])));
    }

    // Prices the types a customer ticked ($posted, from addons[]) against the chosen rate row ($rate, null when
    // the program has none). Prices come from the database only. On a problem returns [] and sets $error.
    public static function select($rate, $posted, &$error)
    {
        $error = '';
        if ($posted === null || $posted === '') {
            return [];
        }
        if (! is_array($posted) || count($posted) > count(self::types())) {
            $error = 'ข้อมูลบริการเสริมไม่ถูกต้อง';

            return [];
        }
        $prices = self::prices($rate);
        $lines = [];
        foreach (array_unique($posted, SORT_REGULAR) as $type) {
            if (! is_string($type) || ! isset(self::types()[$type])) {
                $error = 'ข้อมูลบริการเสริมไม่ถูกต้อง';

                return [];
            }
            if (! isset($prices[$type])) {
                $error = self::label($type).'ไม่มีให้เลือกในระดับบริการและจำนวนผู้เดินทางนี้ กรุณาเลือกใหม่หรือสอบถามทีมงาน';

                return [];
            }
            $lines[] = [
                'addon_type' => $type,
                'label' => self::label($type),
                'pricing' => 'group',
                'tier_min' => (int) $rate['min'],
                'tier_max' => (int) $rate['max'],
                'qty' => 1,
                'unit' => 'กรุ๊ป',
                'price' => $prices[$type],
                'amount' => $prices[$type],
                'details' => null,
            ];
        }

        return $lines;
    }

    public static function total(array $lines)
    {
        return round(array_sum(array_map(static fn ($l) => (float) $l['amount'], $lines)), 2);
    }
}
