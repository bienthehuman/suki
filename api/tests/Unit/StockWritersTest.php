<?php

declare(strict_types=1);

it('lets only the ledger and the reservation actions write stock quantities and movements', function () {
    $writers = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app')) as $file) {
        $code = $file->isFile() ? (string) file_get_contents($file->getPathname()) : '';

        if (preg_match("/(stock_levels'\)[^;]*->(insert|update|increment|decrement|delete|upsert)|new StockMovement\(|StockMovement::(query\(\)->)?(create|insert)|stock_movements'\)[^;]*->insert)/s", $code)) {
            $writers[] = $file->getBasename('.php');
        }
    }

    expect($writers)->toEqualCanonicalizing(['PostStockMovement', 'EnsureStockLevels', 'ReserveStock', 'ReleaseStock']);
});
