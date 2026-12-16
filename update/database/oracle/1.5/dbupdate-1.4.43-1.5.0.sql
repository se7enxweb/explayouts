--
-- explayouts 1.4.43 to 1.5.0, Oracle.
--
-- Adds the table explayouts_block_parameter_translation, which holds the
-- translations of block parameters, and the column
-- explayouts_layout.main_language_code, which names the language of the
-- values in explayouts_block_parameter.
-- Adds the column explayouts_rule.activate_with_layout, the identifier of
-- the layout whose publication enables a waiting rule.
--
-- Run it with  php extension/explayouts/bin/php/upgrade.php -s <siteaccess>
-- once per database. The script runs only the statements whose object is
-- still missing and then fills the main language of the existing layouts.
-- Running this file by hand a second time fails on the first statement,
-- because the table already exists.
--

-- The column is nullable: Oracle stores an empty string as NULL, and the
-- upgrade script reads both as "not set".
--

CREATE TABLE explayouts_block_parameter_translation (
    id NUMBER(11,0) NOT NULL,
    block_id NUMBER(11,0) NOT NULL,
    name VARCHAR2(255),
    language_code VARCHAR2(20),
    value CLOB,
    source_hash CHAR(40),
    outdated NUMBER(11,0) DEFAULT 0 NOT NULL,
    modified NUMBER(11,0) DEFAULT 0 NOT NULL,
    CONSTRAINT explayouts_bp_translation_pk PRIMARY KEY (id),
    CONSTRAINT explayouts_bp_translation_uk UNIQUE (block_id, name, language_code)
);

CREATE INDEX explayouts_bp_translation_idx_block ON explayouts_block_parameter_translation(block_id);

CREATE SEQUENCE se_explayouts_block_parameter_ START WITH 1 INCREMENT BY 1 NOCACHE;

CREATE OR REPLACE TRIGGER explayouts_block_para_4c5ae_tr BEFORE INSERT ON explayouts_block_parameter_translation FOR EACH ROW WHEN (new.id IS NULL) BEGIN SELECT se_explayouts_block_parameter_.nextval INTO :new.id FROM dual; END;;

ALTER TABLE explayouts_layout ADD (main_language_code VARCHAR2(20));

ALTER TABLE explayouts_rule ADD (activate_with_layout VARCHAR2(255));
