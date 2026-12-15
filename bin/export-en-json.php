<?php

declare(strict_types=1);

$a = include dirname(__DIR__).'/resources/lang/en/chatter.php';

function flat(array $a, string $p = ''): array
{
    $o = [];
    foreach ($a as $k => $v) {
        $kk = $p === '' ? (string) $k : "{$p}.{$k}";
        if (is_array($v)) {
            $o += flat($v, $kk);
        } else {
            $o[$kk] = $v;
        }
    }

    return $o;
}

echo json_encode(flat($a), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n";
