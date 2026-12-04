--
-- explayouts 1.4.57 to 1.4.58, SQLite.
--
-- See the MySQL file of the same name for why, and run
-- extension/explayouts/bin/php/backfill_block_uuids.php after it. SQLite has no
-- ADD COLUMN IF NOT EXISTS: run once.
--

ALTER TABLE explayouts_block ADD COLUMN uuid varchar(36) NOT NULL DEFAULT '';
CREATE INDEX IF NOT EXISTS idx_block_uuid ON explayouts_block ( uuid );
