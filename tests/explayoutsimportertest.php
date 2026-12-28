<?php
/**
 * The layout import (expLayoutsImporter) and the class of the export (expLayoutsExporter), without the kernel: the
 * layout classes and eZDB are stand-ins that record what is stored.
 *
 * Run directly with:
 *   php tests/explayoutsimportertest.php
 *
 *  IM-01 - the export class is expLayoutsExporter, as the layout list calls it (it was expLayoutsExponentialorter)
 *  IM-02 - both export forms import: this extension's (version 1, parameters as a map) and the layout editor's (no
 *          version, parameters as a list of name/value pairs, an empty collection list)
 *  IM-03 - the layout is a draft whatever the export says; rules come along disabled with known types only
 *  IM-04 - an unknown layout type, an unknown block definition, another version or a field of the wrong kind imports
 *          nothing
 *  IM-05 - one transaction: a failure halfway (also an Error) rolls back once and is logged; a commit that fails is
 *          a failed import
 *  IM-06 - a zone links to a shared layout by its identifier only, not by the row id of another installation
 */

$failures = 0;
function imCheck( $ok, $message )
{
    global $failures;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $message\n";
    if ( !$ok )
        $failures++;
}

class imLog
{
    public static $stored = array();
    public static $parameters = array();
    public static $collections = 0;
    public static $transaction = array();
    public static $failOn = null;
    public static $commitAnswers = true;
    public static $errors = array();
}
class eZDebug
{
    public static function writeError( $message, $label = '' ) { imLog::$errors[] = $message; }
}
class eZDB
{
    public static function instance() { return new self(); }
    public static $open = 0;
    public function begin() { self::$open++; imLog::$transaction[] = 'begin'; }
    public function commit() { self::$open--; imLog::$transaction[] = 'commit'; return imLog::$commitAnswers; }
    public function rollback() { self::$open--; imLog::$transaction[] = 'rollback'; }
    public function transactionCounter() { return self::$open; }
}
class imObject
{
    public $values;
    public function __construct( array $values = array() ) { $this->values = $values; }
    public function attribute( $name ) { return isset( $this->values[$name] ) ? $this->values[$name] : null; }
    public function setAttribute( $name, $value ) { $this->values[$name] = $value; }
    public function store()
    {
        if ( imLog::$failOn === static::class )
            throw new RuntimeException( 'Lost connection' );
        if ( imLog::$failOn === 'Error ' . static::class )
            throw new TypeError( 'Broken value' );
        if ( !isset( $this->values['id'] ) )
            $this->values['id'] = count( imLog::$stored ) + 1;
        imLog::$stored[] = array( static::class, $this->values );
    }
}
class expLayoutsLayout extends imObject
{
    public static function create( $identifier ) { return new self( array( 'identifier' => $identifier, 'status' => 1 ) ); }
    public static function fetchByIdentifier( $identifier, $status ) { return $identifier === 'shared_header' ? new self( array( 'id' => 77 ) ) : false; }
}
class expLayoutsZone extends imObject
{
    public static function create( $layoutId, $identifier, $status = 1 ) { return new self( array( 'layout_id' => $layoutId, 'identifier' => $identifier, 'status' => $status ) ); }
}
class expLayoutsBlock extends imObject
{
    /** The display settings have their own tests (HistorySqliteTest); here the tables are without them */
    public static function hasExtraColumns() { return false; }
    public static function create( $zoneId, $layoutId, $definition, $name = '' ) { return new self( array( 'zone_id' => $zoneId, 'definition_identifier' => $definition, 'view_type' => 'default', 'status' => 1 ) ); }
}
class expLayoutsBlockParameter
{
    public static function set( $blockId, $name, $value ) { imLog::$parameters[$name] = $value; }
}
class expLayoutsBlockParameterTranslation extends imObject
{
    public static $rows = array();
    public static function set( $blockId, $name, $language, $value, $hash )
    {
        $row = new self( array( 'block_id' => $blockId, 'name' => $name, 'language_code' => $language, 'value' => $value, 'source_hash' => $hash, 'outdated' => 0 ) );
        self::$rows[] = $row;
        return $row;
    }
}
class eZContentLanguage
{
    public static function fetchByLocale( $locale ) { return in_array( $locale, array( 'ger-DE', 'eng-GB' ), true ) ? new self() : false; }
}
class expLayoutsCollection extends imObject
{
    public static function create( $blockId, $type ) { imLog::$collections++; return new self( array( 'block_id' => $blockId, 'collection_type' => $type ) ); }
}
class expLayoutsCollectionItem extends imObject
{
    public static function create( $collectionId, $valueId, $valueType, $itemType ) { return new self( array( 'value_id' => $valueId ) ); }
}
class expLayoutsRule extends imObject
{
    public static function create( $layoutId, $priority = null ) { return new self( array( 'layout_id' => $layoutId, 'priority' => $priority, 'enabled' => 1 ) ); }
}
class expLayoutsRuleTarget extends imObject
{
    public static function create( $ruleId, $type, $value ) { return new self( array( 'rule_id' => $ruleId, 'target_type' => $type, 'target_value' => $value ) ); }
}
class expLayoutsRuleCondition extends imObject
{
    public static function create( $ruleId, $type, $value ) { return new self( array( 'rule_id' => $ruleId, 'condition_type' => $type, 'condition_value' => $value ) ); }
}
class expLayoutsLayoutType
{
    public static function getTypeInfo( $identifier ) { return $identifier === 'layout_1' ? array( 'zones' => array( 'main' ) ) : false; }
}
class expLayoutsBlockHandlerFactory
{
    public static function getBlockInfo( $identifier )
    {
        return in_array( $identifier, array( 'title', 'list' ), true ) ? array( 'view_types' => array( 'title', 'title_big', 'list' ) ) : false;
    }
}

require_once dirname( __DIR__ ) . '/classes/explayoutsresolver.php';
require_once dirname( __DIR__ ) . '/classes/explayoutstranslationtransfer.php';
require_once dirname( __DIR__ ) . '/classes/explayoutsextrafields.php';
require_once dirname( __DIR__ ) . '/classes/explayoutsexporter.php';
require_once dirname( __DIR__ ) . '/classes/explayoutsimporter.php';

$reset = function() { imLog::$stored = array(); imLog::$parameters = array(); imLog::$collections = 0; imLog::$transaction = array(); imLog::$failOn = null;
                      imLog::$commitAnswers = true; imLog::$errors = array(); expLayoutsBlockParameterTranslation::$rows = array(); eZDB::$open = 0; };
$storedOf = function( $class ) { return array_values( array_map( function( $row ) { return $row[1]; }, array_filter( imLog::$stored, function( $row ) use ( $class ) { return $row[0] === $class; } ) ) ); };

// IM-01
imCheck( class_exists( 'expLayoutsExporter', false ) && method_exists( 'expLayoutsExporter', 'exportLayout' ), 'IM-01 expLayoutsExporter exists' );
imCheck( class_exists( 'expLayoutsExponentialorter', false ), 'IM-01 the old name still answers' );

// IM-02: this extension's export
$reset();
$result = expLayoutsImporter::import( array( 'version' => 1, 'identifier' => 'home', 'name' => 'Home', 'layout_type' => 'layout_1',
    'zones' => array( array( 'identifier' => 'main', 'blocks' => array(
        array( 'definition_identifier' => 'title', 'view_type' => 'title_big', 'parameters' => array( 'title' => 'Hello', 'level' => '2' ), 'collection' => false ),
    ) ) ) ) );
imCheck( !isset( $result['error'] ) && imLog::$parameters === array( 'title' => 'Hello', 'level' => '2' ), 'IM-02 version 1 with a parameter map' );
imCheck( $storedOf( 'expLayoutsBlock' )[0]['view_type'] === 'title_big', 'IM-02 a view type of the block is kept' );

// IM-02, IM-03: the layout editor's export
$reset();
$result = expLayoutsImporter::import( array( 'id' => 9, 'identifier' => 'home', 'name' => 'Home', 'layout_type' => 'layout_1', 'status' => 2,
    'zones' => array( array( 'identifier' => 'main', 'status' => 2, 'blocks' => array(
        array( 'definition_identifier' => 'title', 'view_type' => '<script>', 'status' => 2,
               'parameters' => array( array( 'name' => 'title', 'value' => 'Hi' ), array( 'name' => 'level', 'value' => '3' ) ), 'collection' => array() ),
    ) ) ),
    'rules' => array( array( 'enabled' => 1, 'targets' => array( array( 'target_type' => 'path_info_prefix', 'target_value' => '/' ),
                                                                 array( 'target_type' => 'evil', 'target_value' => 'x' ) ),
                             'conditions' => array( array( 'condition_type' => 'sitacess', 'condition_value' => 'x' ) ) ) ) ) );
imCheck( !isset( $result['error'] ) && imLog::$parameters === array( 'title' => 'Hi', 'level' => '3' ), 'IM-02 no version, parameters as a list' );
imCheck( imLog::$collections === 0, 'IM-02 an empty collection list makes no collection' );
$layouts = $storedOf( 'expLayoutsLayout' );
imCheck( (int)$layouts[0]['status'] === 1, 'IM-03 the layout is a draft' );
imCheck( (int)$storedOf( 'expLayoutsZone' )[0]['status'] === 1 && (int)$storedOf( 'expLayoutsBlock' )[0]['status'] === 1, 'IM-03 its zones and blocks too' );
imCheck( $storedOf( 'expLayoutsBlock' )[0]['view_type'] === 'default', 'IM-03 an unknown view type is not taken' );
$rules = $storedOf( 'expLayoutsRule' );
imCheck( count( $rules ) === 1 && $rules[0]['enabled'] === 0, 'IM-03 the rule comes along disabled' );
imCheck( array_column( $storedOf( 'expLayoutsRuleTarget' ), 'target_type' ) === array( 'path_info_prefix' ), 'IM-03 with its known target' );
imCheck( imLog::$transaction === array( 'begin', 'commit' ), 'IM-05 in a transaction' );

// IM-04
foreach ( array(
    'layout type' => array( 'identifier' => 'x', 'name' => 'X', 'layout_type' => '../evil', 'zones' => array() ),
    'block' => array( 'identifier' => 'x', 'name' => 'X', 'layout_type' => 'layout_1', 'zones' => array( array( 'identifier' => 'main', 'blocks' => array( array( 'definition_identifier' => 'nope' ) ) ) ) ),
    'version' => array( 'version' => 3, 'identifier' => 'x', 'name' => 'X', 'layout_type' => 'layout_1', 'zones' => array() ),
    'zones' => array( 'identifier' => 'x', 'name' => 'X', 'layout_type' => 'layout_1', 'zones' => 'main' ),
    'block name' => array( 'identifier' => 'x', 'name' => 'X', 'layout_type' => 'layout_1', 'zones' => array( array( 'identifier' => 'main', 'blocks' => array( array( 'definition_identifier' => 'title', 'name' => array( 'x' ) ) ) ) ) ),
    'name' => array( 'identifier' => 'x', 'name' => array( 'X' ), 'layout_type' => 'layout_1' ),
) as $what => $export )
{
    $reset();
    $result = expLayoutsImporter::import( $export );
    imCheck( isset( $result['error'] ) && imLog::$stored === array() && imLog::$transaction === array(), "IM-04 refused before writing: $what" );
}

// IM-05
$export = array( 'identifier' => 'x', 'name' => 'X', 'layout_type' => 'layout_1',
                 'zones' => array( array( 'identifier' => 'main', 'blocks' => array( array( 'definition_identifier' => 'title' ) ) ) ) );
$reset();
imLog::$failOn = 'expLayoutsBlock';
$result = expLayoutsImporter::import( $export );
imCheck( isset( $result['error'] ) && imLog::$transaction === array( 'begin', 'rollback' ) && count( imLog::$errors ) === 1, 'IM-05 a failure halfway rolls back and is logged' );
$reset();
imLog::$failOn = 'Error expLayoutsBlock';
$result = expLayoutsImporter::import( $export );
imCheck( isset( $result['error'] ) && imLog::$transaction === array( 'begin', 'rollback' ), 'IM-05 an Error too' );
$reset();
imLog::$commitAnswers = false;
$result = expLayoutsImporter::import( $export );
imCheck( isset( $result['error'] ) && imLog::$transaction === array( 'begin', 'commit' ) && count( imLog::$errors ) === 1, 'IM-05 a failed commit is a failed import, no second rollback' );

// IM-06
$reset();
expLayoutsImporter::import( array( 'identifier' => 'x', 'name' => 'X', 'layout_type' => 'layout_1', 'zones' => array(
    array( 'identifier' => 'header', 'linked_layout_id' => 7 ),
    array( 'identifier' => 'footer', 'linked_layout_id' => 7, 'linked_layout_identifier' => 'shared_header', 'linked_zone_identifier' => 'bottom' ) ) ) );
$zones = $storedOf( 'expLayoutsZone' );
imCheck( !isset( $zones[0]['linked_layout_id'] ), 'IM-06 a row id alone links nothing' );
imCheck( $zones[1]['linked_layout_id'] === 77 && $zones[1]['linked_zone_identifier'] === 'bottom', 'IM-06 the identifier links the shared layout of this installation' );

// IM-07: main language and translations (version 2), and the older files without them
$reset();
$result = expLayoutsImporter::import( array( 'version' => 1, 'identifier' => 'home', 'name' => 'Home', 'layout_type' => 'layout_1',
    'zones' => array( array( 'identifier' => 'main', 'blocks' => array( array( 'definition_identifier' => 'title', 'parameters' => array( 'title' => 'Hello' ) ) ) ) ) ) );
imCheck( !isset( $result['error'] ) && !isset( $storedOf( 'expLayoutsLayout' )[0]['main_language_code'] ) && expLayoutsBlockParameterTranslation::$rows === array()
    && $result['unknown_languages'] === array(), 'IM-07 a file without them: the layout keeps the site language and no translation is written' );

$version2 = array( 'version' => 2, 'identifier' => 'home', 'name' => 'Home', 'layout_type' => 'layout_1', 'main_language' => 'ger-DE',
    'zones' => array( array( 'identifier' => 'main', 'blocks' => array( array( 'definition_identifier' => 'title', 'parameters' => array( 'title' => 'Hallo' ),
        'translations' => array(
            'eng-GB' => array( 'title' => array( 'value' => 'Hello', 'source_hash' => 'abc', 'outdated' => false ) ),
            'dut-NL' => array( 'title' => array( 'value' => 'Hallo NL', 'source_hash' => 'def', 'outdated' => true ) ),
        ) ) ) ) ) );
$reset();
$result = expLayoutsImporter::import( $version2 );
$rows = expLayoutsBlockParameterTranslation::$rows;
imCheck( !isset( $result['error'] ) && $storedOf( 'expLayoutsLayout' )[0]['main_language_code'] === 'ger-DE', 'IM-07 the main language of the file' );
imCheck( count( $rows ) === 2 && $rows[0]->attribute( 'value' ) === 'Hello' && $rows[0]->attribute( 'source_hash' ) === 'abc' && (int)$rows[0]->attribute( 'outdated' ) === 0, 'IM-07 a translation with its hash' );
imCheck( $rows[1]->attribute( 'language_code' ) === 'dut-NL' && (int)$rows[1]->attribute( 'outdated' ) === 1, 'IM-07 the outdated flag' );
imCheck( $result['unknown_languages'] === array( 'dut-NL' ), 'IM-07 the language the site lacks is kept and named' );

foreach ( array(
    'main language' => array_merge( $version2, array( 'main_language' => '../x' ) ),
    'translations' => array( 'identifier' => 'x', 'name' => 'X', 'layout_type' => 'layout_1', 'zones' => array( array( 'identifier' => 'main', 'blocks' => array(
        array( 'definition_identifier' => 'title', 'translations' => array( 'eng GB' => array() ) ) ) ) ) ),
    'translation entry' => array( 'identifier' => 'x', 'name' => 'X', 'layout_type' => 'layout_1', 'zones' => array( array( 'identifier' => 'main', 'blocks' => array(
        array( 'definition_identifier' => 'title', 'translations' => array( 'eng-GB' => array( 'title' => 'Hello' ) ) ) ) ) ) ),
) as $what => $export )
{
    $reset();
    $result = expLayoutsImporter::import( $export );
    imCheck( isset( $result['error'] ) && imLog::$stored === array(), "IM-07 refused before writing: $what" );
}

echo $failures ? "$failures failed\n" : "all passed\n";
exit( $failures ? 1 : 0 );
