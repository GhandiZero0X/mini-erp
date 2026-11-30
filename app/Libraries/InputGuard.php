<?php

namespace App\Libraries;

/**
 * Pengaman input data master: tolak tanda kutip & karakter berbahaya, rapikan spasi.
 * Dipakai bersama oleh semua Service.
 */
final class InputGuard
{
    public const MESSAGE       = 'Tidak boleh mengandung tanda kutip (\' "), backtick, atau garis miring terbalik.';
    public const MESSAGE_SPACE = 'Tidak boleh mengandung spasi.';

    /** Ada karakter terlarang? $allowNewline true untuk textarea (alamat). */
    public static function hasForbidden(string $v, bool $allowNewline = false): bool
    {
        if (preg_match('/[\'"`\\\\]/u', $v) === 1) {
            return true;
        }

        $control = $allowNewline ? '/[^\P{C}\r\n]/u' : '/\p{C}/u';
        $r       = preg_match($control, $v);

        return $r === 1 || $r === false; // false = UTF-8 rusak, ikut ditolak
    }

    /** Ada spasi (termasuk tab, NBSP, dan spasi Unicode)? */
    public static function hasSpace(string $v): bool
    {
        return preg_match('/[\s\p{Z}]/u', $v) === 1;
    }

    /** Buang spasi di tepi saja (untuk kode/username). */
    public static function trimAll(string $v): string
    {
        return preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $v) ?? '';
    }

    /** Trim + rapatkan semua spasi/tab/NBSP/newline menjadi satu spasi (untuk nama). */
    public static function squish(string $v): string
    {
        return trim(preg_replace('/[\s\p{Z}]+/u', ' ', $v) ?? '');
    }

    /** Untuk textarea: spasi/tab dirapatkan, baris baru dipertahankan (maks. 1 baris kosong). */
    public static function squishLines(string $v): string
    {
        $v = str_replace(["\r\n", "\r"], "\n", $v);
        $v = preg_replace('/[\t\p{Z}]+/u', ' ', $v) ?? '';
        $v = preg_replace('/ ?\n ?/', "\n", $v) ?? '';
        $v = preg_replace('/\n{3,}/', "\n\n", $v) ?? '';

        return trim($v);
    }

    /** Kata kunci pencarian: karakter terlarang dibuang, spasi dirapikan, maks. 100 karakter. */
    public static function cleanSearch(mixed $q): string
    {
        $q = is_string($q) ? $q : '';
        $q = preg_replace('/[\'"`\\\\]|\p{C}/u', '', $q) ?? '';

        return mb_substr(self::squish($q), 0, 100);
    }
}
