<?php
/**
 * The Language limitation of the layout edit policies with real roles and policies on a throwaway database:
 * expLayoutsLanguageAccess reads what eZUser::hasAccessTo() answers for a user limited to English, a user with
 * several policies and a user without the limitation.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/LanguageAccessDbTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/fixtures/explayoutsdatabasetestcase.php';

#[Group( 'database' )]
class LanguageAccessDbTest extends expLayoutsDatabaseTestCase
{
    const ADMIN_ID = 14;

    private static int $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        eZContentLanguage::fetchByLocale( 'eng-GB', true );
        eZContentLanguage::fetchByLocale( 'ger-DE', true );
        eZContentLanguage::fetchByLocale( 'fre-FR', true );
        eZContentLanguage::expireCache();
    }

    /**
     * A user of its own (no groups, so only the role given here applies).
     *
     * @param array $policies array( array( module, function, limitations ), ... )
     */
    private function userWithRole( array $policies ): eZUser
    {
        $class = eZContentClass::fetchByIdentifier( 'user' );
        if ( !$class instanceof eZContentClass )
            $this->markTestSkipped( 'needs the user class' );
        $object = $class->instantiate( self::ADMIN_ID );
        $userId = (int)$object->attribute( 'id' );
        $user = eZUser::create( $userId );
        $user->setAttribute( 'login', 'la-' . ++self::$counter . '-' . bin2hex( random_bytes( 3 ) ) );
        $user->setAttribute( 'email', $user->attribute( 'login' ) . '@example.invalid' );
        $user->store();

        $role = eZRole::create( 'Layout languages ' . $user->attribute( 'login' ) );
        $role->store();
        foreach ( $policies as $policy )
            $role->appendPolicy( $policy[0], $policy[1], isset( $policy[2] ) ? $policy[2] : array() );
        $role->assignToUser( $userId );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $userId );
        return eZUser::fetch( $userId );
    }

    private function layout( string $identifier, int $status, string $mainLanguage ): expLayoutsLayout
    {
        $db = eZDB::instance();
        $db->query( "INSERT INTO explayouts_layout ( identifier, name, layout_type, main_language_code, shared, status, created, modified ) VALUES ( '"
            . $db->escapeString( $identifier ) . "', 'L', 'page', '" . $db->escapeString( $mainLanguage ) . "', 0, $status, 1, 1 )" );
        return expLayoutsLayout::fetch( (int)$db->lastSerialID( 'explayouts_layout', 'id' ) );
    }

    public function testATranslatorLimitedToEnglish(): void
    {
        $user = $this->userWithRole( array( array( 'explayouts_ui_api', 'edit', array( 'Language' => array( 'eng-GB' ) ) ) ) );

        $this->assertTrue( expLayoutsLanguageAccess::canEdit( 'explayouts_ui_api', 'eng-GB', $user ) );
        $this->assertFalse( expLayoutsLanguageAccess::canEdit( 'explayouts_ui_api', 'fre-FR', $user ) );
        $this->assertFalse( expLayoutsLanguageAccess::canEdit( 'explayouts_ui_api', 'ger-DE', $user ) );
        $this->assertFalse( expLayoutsLanguageAccess::canEdit( 'explayouts_ui_api', 'ENG-GB', $user ), 'another case is another code' );
        $this->assertFalse( expLayoutsLanguageAccess::canEdit( 'explayouts_ui_api', 'xx-XX', $user ), 'an unknown code' );
        $this->assertFalse( expLayoutsLanguageAccess::canEdit( 'explayouts_ui_api', '', $user ), 'no single language' );
        $this->assertFalse( expLayoutsLanguageAccess::canEdit( 'explayouts_ui_api', null, $user ), 'no single language' );
        $this->assertSame( array( 'eng-GB' ), expLayoutsLanguageAccess::editableLanguages( 'explayouts_ui_api', $user ) );
        $this->assertTrue( expLayoutsLanguageAccess::hasEditPolicy( 'explayouts_ui_api', $user ) );

        // the limitation is per policy: the other two modules' edit policies are not given
        $this->assertFalse( expLayoutsLanguageAccess::canEdit( 'explayouts', 'eng-GB', $user ) );
        $this->assertFalse( expLayoutsLanguageAccess::hasEditPolicy( 'explayouts_ui', $user ) );
        $this->assertSame( array(), expLayoutsLanguageAccess::editableLanguages( 'explayouts_ui', $user ) );
    }

    public function testStructureFollowsTheMainLanguageOfTheDraft(): void
    {
        $user = $this->userWithRole( array( array( 'explayouts_ui', 'edit', array( 'Language' => array( 'eng-GB' ) ) ) ) );
        $german = $this->layout( 'la-german', 2, 'ger-DE' );
        $published = $this->layout( 'la-switched', 2, 'ger-DE' );
        $draft = $this->layout( 'la-switched', 1, 'eng-GB' );

        $this->assertFalse( expLayoutsLanguageAccess::canEditLayout( 'explayouts_ui', $german, $user ) );
        $this->assertSame( 'eng-GB', expLayoutsLanguageAccess::structureLanguageOf( $published ), 'the draft is what is edited' );
        $this->assertTrue( expLayoutsLanguageAccess::canEditLayout( 'explayouts_ui', $published, $user ) );
        $this->assertTrue( expLayoutsLanguageAccess::canEditLayout( 'explayouts_ui', $draft, $user ) );
    }

    public function testSeveralPoliciesAndLanguagesTheSiteDoesNotHave(): void
    {
        $user = $this->userWithRole( array(
            array( 'explayouts', 'edit', array( 'Language' => array( 'dut-NL' ) ) ),
            array( 'explayouts', 'edit', array( 'Language' => array( 'fre-FR', 'ger-DE' ) ) ),
        ) );

        $this->assertTrue( expLayoutsLanguageAccess::canEdit( 'explayouts', 'fre-FR', $user ) );
        $this->assertTrue( expLayoutsLanguageAccess::canEdit( 'explayouts', 'ger-DE', $user ) );
        $this->assertFalse( expLayoutsLanguageAccess::canEdit( 'explayouts', 'dut-NL', $user ), 'named, but no language of the site' );
        $this->assertFalse( expLayoutsLanguageAccess::canEdit( 'explayouts', 'eng-GB', $user ) );
        $this->assertSame( array( 'ger-DE', 'fre-FR' ), self::sorted( expLayoutsLanguageAccess::editableLanguages( 'explayouts', $user ) ) );
    }

    public function testWithoutTheLimitationEveryLanguageAsBefore(): void
    {
        $user = $this->userWithRole( array(
            array( 'explayouts_ui_api', 'edit', array( 'Language' => array( 'eng-GB' ) ) ),
            array( 'explayouts_ui_api', 'edit' ),
        ) );
        $german = $this->layout( 'la-free', 2, 'ger-DE' );

        $this->assertTrue( expLayoutsLanguageAccess::canEdit( 'explayouts_ui_api', 'fre-FR', $user ) );
        $this->assertTrue( expLayoutsLanguageAccess::canEdit( 'explayouts_ui_api', null, $user ) );
        $this->assertTrue( expLayoutsLanguageAccess::canEditLayout( 'explayouts_ui_api', $german, $user ) );
        $this->assertNull( expLayoutsLanguageAccess::editableLanguages( 'explayouts_ui_api', $user ) );
    }

    private static function sorted( ?array $locales ): ?array
    {
        if ( $locales === null )
            return null;
        $order = array( 'ger-DE' => 0, 'fre-FR' => 1 );
        usort( $locales, function ( $a, $b ) use ( $order ) { return ( $order[$a] ?? 9 ) <=> ( $order[$b] ?? 9 ); } );
        return $locales;
    }
}
