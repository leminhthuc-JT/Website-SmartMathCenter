<?php
require __DIR__ . '/../vendor/autoload.php';
try {
    $c = new MongoDB\Client('mongodb://127.0.0.1:27017', ['serverSelectionTimeoutMS' => 3000]);
    $dbs = iterator_to_array($c->listDatabases());
    foreach ($dbs as $db) { echo $db->getName(), ' docs=', ($db->getName() === 'QuanLyTrungTam' ? $c->selectDatabase('QuanLyTrungTam')->listCollections()->count() : '-'), PHP_EOL; }
    $db = $c->selectDatabase('QuanLyTrungTam');
    foreach ($db->listCollections() as $col) { echo 'COLL ', $col->getName(), ' ', $db->{$col->getName()}->countDocuments(), PHP_EOL; }
} catch (Throwable $e) {
    echo 'MONGO ERROR: ', $e->getMessage(), PHP_EOL;
}
