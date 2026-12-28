--
-- explayouts 1.5 to 1.6, Oracle.
--
-- Adds the table explayouts_layout_version: one row for each published version
-- of a layout that a later publish replaced, with its zones, blocks and
-- collections as JSON (expLayoutsHistory). No existing table is changed.
--
-- Run it with  php extension/explayouts/bin/php/upgrade.php -s <siteaccess>
-- once per database. The script runs only the statements whose object is still
-- missing. Until then layouts are shown, edited and published as before, and no
-- old versions are kept.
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
