--
-- explayouts 1.4.57 to 1.4.58, MySQL.
--
-- explayouts_block.uuid: the identity of a block across the draft and the publish of
-- its layout (createDraft() and publish() copy the rows under new ids and keep it).
-- The rows already there get their uuids from
--
--     php bin/php/ezexec.php extension/explayouts/bin/php/backfill_block_uuids.php
--
-- which gives the blocks of a layout's draft the uuids of the published blocks they
-- were copied from. Run this file once, then the script; until then the GraphQL API
-- answers a block without a uuid with a stand-in that changes on publish.
--

ALTER TABLE explayouts_block ADD COLUMN uuid varchar(36) NOT NULL DEFAULT '';
ALTER TABLE explayouts_block ADD INDEX idx_block_uuid ( uuid );
