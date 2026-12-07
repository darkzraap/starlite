<?php

namespace App\Support;

/** Pencocokan kolom PIC sales (bisa "Arya / David") dengan nama satu PIC, seperti picMatches_ di Code.gs. */
final class PicMatcher
{
    /** @return list<string> */
    public static function split(?string $value): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/[\/,;&]+/', (string) $value)),
            fn ($name) => $name !== '' && $name !== '-',
        ));
    }

    public static function matches(?string $salesPic, ?string $picName): bool
    {
        $target = self::normalize($picName);
        if ($target === '') {
            return false;
        }
        if (self::normalize($salesPic) === $target) {
            return true;
        }

        foreach (self::split($salesPic) as $name) {
            if (self::normalize($name) === $target) {
                return true;
            }
        }

        return false;
    }

    private static function normalize(?string $value): string
    {
        return preg_replace('/\s+/', ' ', strtolower(trim((string) $value)));
    }
}
