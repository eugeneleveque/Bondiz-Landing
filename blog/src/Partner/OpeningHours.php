<?php

namespace App\Partner;

/**
 * Horaires d'un jour, saisis en créneaux (fermé, ou un à deux créneaux
 * début / fin au format HH:MM) et stockés dans Strapi sous forme de texte
 * uniforme : « Fermé », « 12h – 23h » ou « 12h – 15h / 18h – 22h ».
 * Le texte reste lisible tel quel par l'application et la fiche publique.
 */
final class OpeningHours
{
    public const CLOSED = 'Fermé';
    public const MAX_SLOTS = 2;

    /**
     * Texte enregistré → saisie. Renvoie null si le texte ne suit pas le
     * format (ancienne saisie libre) : il est alors gardé tel quel.
     *
     * @return array{closed: bool, slots: list<array{0: string, 1: string}>}|null
     */
    public static function parse(?string $text): ?array
    {
        $text = trim((string) $text);
        if ('' === $text) {
            return ['closed' => false, 'slots' => []];
        }

        if (preg_match('/^ferm[ée]e?$/iu', $text)) {
            return ['closed' => true, 'slots' => []];
        }

        $slots = [];
        foreach (preg_split('/\s*(?:\/|,|;|\bet\b)\s*/iu', $text) as $part) {
            if (!preg_match('/^(\d{1,2})\s*(?:[h:]\s*(\d{2})?)?\s*(?:-|–|—|à|a)\s*(\d{1,2})\s*(?:[h:]\s*(\d{2})?)?$/iu', $part, $m)) {
                return null;
            }

            $debut = self::time((int) $m[1], (int) ($m[2] ?? 0));
            $fin = self::time((int) $m[3], (int) ($m[4] ?? 0));
            if (null === $debut || null === $fin) {
                return null;
            }

            $slots[] = [$debut, $fin];
        }

        if (\count($slots) > self::MAX_SLOTS) {
            return null;
        }

        return ['closed' => false, 'slots' => $slots];
    }

    /**
     * Saisie → texte enregistré (null si rien n'est rempli).
     *
     * @param list<array{0: ?string, 1: ?string}> $slots heures « HH:MM »
     */
    public static function format(bool $closed, array $slots): ?string
    {
        if ($closed) {
            return self::CLOSED;
        }

        $parts = [];
        foreach ($slots as [$debut, $fin]) {
            if ($debut && $fin) {
                $parts[] = self::label($debut).' – '.self::label($fin);
            }
        }

        return $parts ? implode(' / ', $parts) : null;
    }

    /** « 12:00 » → « 12h », « 12:30 » → « 12h30 ». */
    private static function label(string $time): string
    {
        [$h, $min] = array_map('intval', explode(':', $time) + [1 => 0]);

        return $h.'h'.($min ? \sprintf('%02d', $min) : '');
    }

    private static function time(int $h, int $min): ?string
    {
        if (24 === $h && 0 === $min) {
            $h = 0;
        }

        return $h <= 23 && $min <= 59 ? \sprintf('%02d:%02d', $h, $min) : null;
    }
}
