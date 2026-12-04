--
-- explayouts 1.4.57 to 1.4.58, Oracle.
--
-- See the MySQL file of the same name for why, and run
-- extension/explayouts/bin/php/backfill_block_uuids.php after it. Run once.
--

ALTER TABLE explayouts_block ADD ( uuid VARCHAR2(36) );
CREATE INDEX explayouts_block_idx_uuid ON explayouts_block(uuid);
