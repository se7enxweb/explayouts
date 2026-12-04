--
-- explayouts 1.4.57 to 1.4.58, PostgreSQL.
--
-- See the MySQL file of the same name for why, and run
-- extension/explayouts/bin/php/backfill_block_uuids.php after it. Safe to run more
-- than once.
--

ALTER TABLE explayouts_block ADD COLUMN IF NOT EXISTS uuid character varying(36) DEFAULT ''::character varying NOT NULL;
CREATE INDEX IF NOT EXISTS idx_block_uuid ON explayouts_block USING btree ( uuid );
