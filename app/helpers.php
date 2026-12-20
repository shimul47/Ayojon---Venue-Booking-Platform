<?php

if (! function_exists('taka')) {
    /**
     * Format an amount in BDT, e.g. taka(25000) => "৳25,000", taka(12.5) => "৳12.50".
     */
    function taka(int|float|string|null $amount): string
    {
        $amount = (float) ($amount ?? 0);
        $decimals = floor($amount) == $amount ? 0 : 2;

        return ($amount < 0 ? '−' : '').'৳'.number_format(abs($amount), $decimals);
    }
}

if (! function_exists('to_paisa')) {
    /** Whole paisa, to compare and calculate exactly (Stripe counts this way too): "9000.50" => 900050. */
    function to_paisa(int|float|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}

if (! function_exists('from_paisa')) {
    /** 900050 => "9000.50", as stored in the database. */
    function from_paisa(int $paisa): string
    {
        return number_format($paisa / 100, 2, '.', '');
    }
}

if (! function_exists('dot_key')) {
    /** Form field name to validation key: "slots[0][name]" => "slots.0.name", "amenities[]" => "amenities". */
    function dot_key(string $name): string
    {
        return trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    }
}

if (! function_exists('time_label')) {
    /**
     * "17:00:00" => "5:00 PM". Midnight at the end of a day is stored as "24:00:00" and shown as "12:00 AM".
     */
    function time_label(?string $time): string
    {
        if ($time === null || $time === '') {
            return '';
        }

        [$hours, $minutes] = array_map('intval', explode(':', $time));
        $hours %= 24;

        return sprintf('%d:%02d %s', $hours % 12 ?: 12, $minutes, $hours < 12 ? 'AM' : 'PM');
    }
}

if (! function_exists('time_input')) {
    /** "17:00:00" => "17:00" for <input type="time">; "24:00:00" => "00:00". */
    function time_input(?string $time): string
    {
        return $time ? substr(str_starts_with($time, '24') ? '00:00' : $time, 0, 5) : '';
    }
}
