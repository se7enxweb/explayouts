--
-- explayouts 1.5 to 1.6, Oracle.
--
-- Adds the table explayouts_layout_version: one row for each published version
-- of a layout that a later publish replaced, with its zones, blocks and
-- collections as JSON (expLayoutsHistory).
--
-- Adds columns to three tables: the description of a layout; the view type and
-- the settings (visibility) of a collection item; the settings (visibility,
-- cache) and the two language flags of a block. A row without settings behaves
-- as before. The columns of explayouts_block come last: the extension uses the
-- new columns when they are there.
--
-- Run it with  php extension/explayouts/bin/php/upgrade.php -s <siteaccess>
-- once per database. The script runs only the statements whose object is still
-- missing. Until then layouts are shown, edited and published as before, without
-- old versions and without the new settings.
--

CREATE TABLE explayouts_layout_version (
    id NUMBER(11,0) NOT NULL,
    layout_identifier VARCHAR2(255),
    layout_created NUMBER(11,0) DEFAULT 0 NOT NULL,
    version NUMBER(11,0) DEFAULT 0 NOT NULL,
    layout_id NUMBER(11,0) DEFAULT 0 NOT NULL,
    name VARCHAR2(255),
    published NUMBER(11,0) DEFAULT 0 NOT NULL,
    archived NUMBER(11,0) DEFAULT 0 NOT NULL,
    data CLOB,
    CONSTRAINT explayouts_layout_version_pk PRIMARY KEY (id)
);

CREATE UNIQUE INDEX explayouts_layout_version_uk ON explayouts_layout_version(layout_identifier, version);

CREATE SEQUENCE se_explayouts_layout_version START WITH 1 INCREMENT BY 1 NOCACHE;

CREATE OR REPLACE TRIGGER explayouts_layout_versio_id_tr BEFORE INSERT ON explayouts_layout_version FOR EACH ROW WHEN (new.id IS NULL) BEGIN SELECT se_explayouts_layout_version.nextval INTO :new.id FROM dual; END;;

ALTER TABLE explayouts_layout ADD (description CLOB);
ALTER TABLE explayouts_collection_item ADD (view_type VARCHAR2(255));
ALTER TABLE explayouts_collection_item ADD (config CLOB);
ALTER TABLE explayouts_block ADD (translatable NUMBER(11,0) DEFAULT 1 NOT NULL);
ALTER TABLE explayouts_block ADD (always_available NUMBER(11,0) DEFAULT 1 NOT NULL);
ALTER TABLE explayouts_block ADD (config CLOB);
