<?php

require __DIR__.'/../../vendor/autoload.php';

use Skrynya\Laravel\Shortflake\Shortflake;

$generator = new Shortflake(0, (int) $argv[1]);
$ids = [];
for ($i = 0; $i < 80; $i++) {
    $ids[] = $generator->next();
}
echo json_encode($ids, JSON_THROW_ON_ERROR);
