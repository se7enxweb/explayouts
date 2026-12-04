<?php
// @description Give every block without a uuid one (after the 1.4.57 to 1.4.58 database update): backfill_block_uuids.php
// The blocks of a layout's draft take the uuid of the published block they were copied from; blocks with a uuid keep
// it, so the helper can run more than once.
if ( !isset( $script ) && !isset( $options ) ) { require __DIR__ . '/inc/standalone.php'; return; }

$counts = expLayoutsBlock::backfillUuids();
echo 'Blocks given a new uuid: ' . (int)$counts['assigned'] . "\n";
echo 'Draft blocks given the uuid of their published block: ' . (int)$counts['matched'] . "\n";
