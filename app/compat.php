<?php
// Compatibility layer: lets the site run on PHP builds where optional extensions (mbstring, ctype) are not enabled,
// which is common right after switching the PHP version in a hosting control panel. Real extension functions are always preferred.
if (!function_exists('mb_internal_encoding')) { function mb_internal_encoding($e = null) { return $e === null ? 'UTF-8' : true; } }
if (!function_exists('mb_strlen')) {
    function mb_strlen($s, $enc = null) { $s = (string)$s; $n = @preg_match_all('/./su', $s, $m); return $n === false ? strlen($s) : $n; }
}
if (!function_exists('mb_substr')) {
    function mb_substr($s, $start, $len = null, $enc = null) {
        $s = (string)$s;
        if (@preg_match_all('/./su', $s, $m) === false) return $len === null ? substr($s, $start) : substr($s, $start, $len);
        return implode('', array_slice($m[0], $start, $len));
    }
}
if (!function_exists('mb_strtoupper')) { function mb_strtoupper($s, $enc = null) { return strtoupper((string)$s); } }
if (!function_exists('mb_strtolower')) { function mb_strtolower($s, $enc = null) { return strtolower((string)$s); } }
if (!function_exists('mb_strimwidth')) {
    function mb_strimwidth($s, $start, $width, $trim = '', $enc = null) {
        $s = (string)$s; if (mb_strlen($s) - $start <= $width) return mb_substr($s, $start);
        return mb_substr($s, $start, max(0, $width - mb_strlen($trim))) . $trim;
    }
}
if (!function_exists('ctype_digit')) { function ctype_digit($t) { return is_string($t) && $t !== '' && preg_match('/^[0-9]+$/', $t) === 1; } }
if (!function_exists('ctype_space')) { function ctype_space($t) { return is_string($t) && $t !== '' && preg_match('/^\s+$/', $t) === 1; } }
