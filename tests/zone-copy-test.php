<?php

// Only run against the disposable shop used to validate an installed ZIP.
if (PHP_SAPI !== 'cli' || !getenv('PRETTYBLOCKS_RELEASE_ARCHIVE')) {
    exit(1);
}

require '/var/www/html/config/config.inc.php';
Module::getInstanceByName('prettyblocks');

$db = Db::getInstance();
$shop = (int) Context::getContext()->shop->id;
$lang = (int) Context::getContext()->language->id;
$zone = uniqid('test_copy_zone_');

if (!$db->execute('START TRANSACTION')) {
    throw new RuntimeException('Cannot start zone copy test.');
}
try {
    // Insert in reverse display order, then paste into the source zone.
    foreach ([2, 1] as $position) {
        $db->insert('prettyblocks', [
            'id_shop' => $shop, 'id_lang' => $lang, 'zone_name' => $zone,
            'position' => $position, 'instance_id' => $zone . $position,
            'code' => 'prettyblocks_custom_text', 'name' => 'Block ' . $position,
            'config' => '{}', 'default_params' => '{}', 'state' => '[]', 'template' => 'default',
        ]);
    }

    PrettyBlocksModel::copyZone($zone, $zone, $lang, $shop);
    $rows = $db->executeS(
        "SELECT instance_id, name FROM `" . _DB_PREFIX_ . "prettyblocks`
         WHERE zone_name = '" . pSQL($zone) . "' AND id_shop = $shop AND id_lang = $lang
         ORDER BY position ASC"
    );
    if (array_column($rows, 'name') !== ['Block 1', 'Block 2', 'Block 1', 'Block 2']) {
        throw new RuntimeException('Zone paste must append the blocks in display order.');
    }
    $ids = array_column($rows, 'instance_id');
    if (array_slice($ids, 0, 2) !== [$zone . '1', $zone . '2']
        || count(array_unique(array_filter($ids))) !== 4) {
        throw new RuntimeException('Zone paste must preserve originals and assign each copy a fresh instance_id.');
    }
} finally {
    $db->execute('ROLLBACK');
}

echo "Zone copy identity and order tests passed.\n";
