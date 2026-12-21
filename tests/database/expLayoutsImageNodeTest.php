<?php
/**
 * The image_node parameter of the blocks that have image_url: a node id that the handlers resolve to the URL of the
 * image's original alias and its alternative text, with image_url as the fallback. On a throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/database/expLayoutsImageNodeTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/../fixtures/explayoutsdatabasetestcase.php';

#[Group( 'database' )]
class expLayoutsImageNodeTest extends expLayoutsDatabaseTestCase
{
    const ADMIN_ID = 14;

    private ?eZUser $previousUser = null;
    private array $files = array();
    private static int $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousUser = eZUser::currentUser();
        eZContentObject::clearCache();
        eZUser::setCurrentlyLoggedInUser( eZUser::fetch( self::ADMIN_ID ), self::ADMIN_ID );
    }

    protected function tearDown(): void
    {
        foreach ( $this->files as $file )
            @unlink( $file );
        if ( $this->previousUser instanceof eZUser )
            eZUser::setCurrentlyLoggedInUser( $this->previousUser, (int)$this->previousUser->attribute( 'contentobject_id' ) );
        parent::tearDown();
    }

    /** A 1x1 PNG of its own colour, so that two files differ. */
    private function png(): string
    {
        $path = sys_get_temp_dir() . '/explayouts-image-node-' . getmypid() . '-' . ++self::$counter . '.png';
        $image = imagecreatetruecolor( 1, 1 );
        imagefill( $image, 0, 0, imagecolorallocate( $image, self::$counter * 40 % 256, 10, 200 ) );
        imagepng( $image, $path );
        $this->files[] = $path;
        return $path;
    }

    /** An image object, published. @return int its node id */
    private function image( string $alt = 'A red square' ): int
    {
        $object = eZContentFunctions::createAndPublishObject( array(
            'parent_node_id' => 2,
            'class_identifier' => 'image',
            'creator_id' => self::ADMIN_ID,
            'attributes' => array( 'name' => 'Image ' . self::$counter, 'image' => $this->png() . '|' . $alt ),
        ) );
        $this->assertInstanceOf( eZContentObject::class, $object, 'the image object is created' );
        return (int)$object->attribute( 'main_node_id' );
    }

    private function values( string $handler, array $parameters ): array
    {
        $instance = new $handler();
        return $instance->getValues( array( 'parameters' => $parameters ) );
    }

    public function testNodeSetGivesTheOriginalUrlAndItsAlt(): void
    {
        $nodeId = $this->image( 'A red square' );
        $resolved = expLayoutsImageNode::resolve( $nodeId );
        $this->assertIsArray( $resolved );
        $this->assertStringStartsWith( '/', $resolved['url'] );
        $this->assertStringContainsString( 'var/', $resolved['url'] );
        $this->assertSame( 'A red square', $resolved['alt'] );

        $hero = $this->values( 'expLayoutsComponentBlockHandler', array( 'image_node' => (string)$nodeId, 'image_url' => '/old.png' ) );
        $this->assertSame( $resolved['url'], $hero['image_url'] );
        $this->assertSame( 'A red square', $hero['image_alt'] );
        $card = $this->values( 'expLayoutsCardBlockHandler', array( 'image_node' => (string)$nodeId ) );
        $this->assertSame( $resolved['url'], $card['image_url'] );
        $features = $this->values( 'expLayoutsFeaturesBlockHandler', array( 'image_node' => (string)$nodeId ) );
        $this->assertSame( $resolved['url'], $features['image_url'] );
        $image = $this->values( 'expLayoutsImageBlockHandler', array( 'image_node' => (string)$nodeId ) );
        $this->assertSame( $resolved['url'], $image['image_url'] );
        $this->assertSame( 'A red square', $image['alt'] );
    }

    /** Below a sub path the URL carries the web root in front, as ezroot writes it; at the host's root it does not. */
    public function testBelowASubPathTheUrlCarriesTheWebRoot(): void
    {
        $nodeId = $this->image();
        $sys = eZSys::instance();
        $previous = $sys->WWWDir;
        try
        {
            $sys->WWWDir = '';
            $atRoot = expLayoutsImageNode::resolve( $nodeId );
            $this->assertIsArray( $atRoot );
            $this->assertStringStartsWith( '/var', $atRoot['url'] );

            $sys->WWWDir = '/sub/path';
            $below = expLayoutsImageNode::resolve( $nodeId );
            $this->assertSame( '/sub/path' . $atRoot['url'], $below['url'] );
            $image = $this->values( 'expLayoutsImageBlockHandler', array( 'image_node' => (string)$nodeId ) );
            $this->assertSame( $below['url'], $image['image_url'] );
        }
        finally
        {
            $sys->WWWDir = $previous;
        }
    }

    public function testReplacedImageGivesTheNewUrl(): void
    {
        $nodeId = $this->image();
        $before = expLayoutsImageNode::resolve( $nodeId );
        $object = eZContentObject::fetchByNodeID( $nodeId );
        $this->assertTrue( eZContentFunctions::updateAndPublishObject( $object, array( 'attributes' => array( 'image' => $this->png() . '|Now blue' ) ) ) );
        eZContentObject::clearCache();

        $after = expLayoutsImageNode::resolve( $nodeId );
        $this->assertNotSame( $before['url'], $after['url'] );
        $this->assertSame( 'Now blue', $after['alt'] );
        $values = $this->values( 'expLayoutsCardBlockHandler', array( 'image_node' => (string)$nodeId ) );
        $this->assertSame( $after['url'], $values['image_url'] );
    }

    public function testRemovedNodeFallsBackToImageUrl(): void
    {
        $this->assertNull( expLayoutsImageNode::resolve( 99999999 ) );
        $this->assertNull( expLayoutsImageNode::resolve( 0 ) );
        $this->assertNull( expLayoutsImageNode::resolve( 'abc' ) );
        // a node without an image attribute
        $folder = new ezpObject( 'folder', 2, self::ADMIN_ID );
        $folder->name = 'No image';
        $folder->publish();
        $this->assertNull( expLayoutsImageNode::resolve( (int)$folder->object->attribute( 'main_node_id' ) ) );

        $values = $this->values( 'expLayoutsComponentBlockHandler', array( 'image_node' => '99999999', 'image_url' => '/fallback.png', 'image_alt' => 'Own' ) );
        $this->assertSame( '/fallback.png', $values['image_url'] );
        $this->assertSame( 'Own', $values['image_alt'] );
        $values = $this->values( 'expLayoutsImageBlockHandler', array( 'image_node' => '99999999', 'image_url' => '/fallback.png' ) );
        $this->assertSame( '/fallback.png', $values['image_url'] );
    }

    public function testPageSpecificAltWins(): void
    {
        $nodeId = $this->image( 'Image text' );
        $values = $this->values( 'expLayoutsComponentBlockHandler', array( 'image_node' => (string)$nodeId, 'image_alt' => 'Page text' ) );
        $this->assertSame( 'Page text', $values['image_alt'] );
        $values = $this->values( 'expLayoutsImageBlockHandler', array( 'image_node' => (string)$nodeId, 'alt' => 'Page text' ) );
        $this->assertSame( 'Page text', $values['alt'] );
    }

    public function testEveryDefinitionWithImageUrlHasImageNode(): void
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        $checked = 0;
        foreach ( $ini->groups() as $group => $settings )
        {
            if ( strpos( $group, 'BlockDefinition_' ) !== 0 )
                continue;
            $content = isset( $settings['ContentParameters'] ) ? (array)$settings['ContentParameters'] : array();
            $handler = isset( $settings['Handler'] ) ? $settings['Handler'] : '';
            if ( !class_exists( $handler ) )
                continue;
            $parameters = ( new $handler() )->getParameters();
            if ( in_array( 'image_url', $content, true ) )
            {
                $this->assertContains( 'image_node', $content, "$group lists image_node" );
                $this->assertArrayHasKey( 'image_node', $parameters, "$handler has image_node" );
                $this->assertSame( 'string', $parameters['image_node']['type'] );
                $this->assertSame( 'Image (node ID)', $parameters['image_node']['name'] );
                $this->assertNotContains( 'image_node', isset( $settings['TranslatableParameters'] ) ? (array)$settings['TranslatableParameters'] : array() );
                ++$checked;
            }
        }
        $this->assertSame( 6, $checked, 'image, card, hero, about, features and lead' );
    }

    /** A user whose only role may read the objects of section 1. */
    private function readerOfSectionOne(): eZUser
    {
        $class = eZContentClass::fetchByIdentifier( 'user' );
        $object = $class->instantiate( self::ADMIN_ID );
        $userId = (int)$object->attribute( 'id' );
        $user = eZUser::create( $userId );
        $user->setAttribute( 'login', 'image-reader-' . bin2hex( random_bytes( 3 ) ) );
        $user->setAttribute( 'email', $user->attribute( 'login' ) . '@example.invalid' );
        $user->store();
        $role = eZRole::create( 'Image reader ' . $user->attribute( 'login' ) );
        $role->store();
        $role->appendPolicy( 'content', 'read', array( 'Section' => array( 1 ) ) );
        $role->assignToUser( $userId );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $userId );
        return eZUser::fetch( $userId );
    }

    public function testViewerWithoutReadRightFallsBackToImageUrl(): void
    {
        $nodeId = $this->image();
        $object = eZContentObject::fetchByNodeID( $nodeId );
        $object->setAttribute( 'section_id', 3 );
        $object->store();
        eZContentObject::clearCache();
        $this->assertIsArray( expLayoutsImageNode::resolve( $nodeId ), 'the administrator reads it' );

        $reader = $this->readerOfSectionOne();
        eZContentObject::clearCache();
        eZUser::setCurrentlyLoggedInUser( $reader, (int)$reader->attribute( 'contentobject_id' ) );
        $this->assertNull( expLayoutsImageNode::resolve( $nodeId ) );
        $values = $this->values( 'expLayoutsCardBlockHandler', array( 'image_node' => (string)$nodeId, 'image_url' => '/fallback.png' ) );
        $this->assertSame( '/fallback.png', $values['image_url'] );
    }

    public function testRemovedImageObjectFallsBackToImageUrl(): void
    {
        $nodeId = $this->image();
        $this->assertIsArray( expLayoutsImageNode::resolve( $nodeId ) );
        $object = eZContentObject::fetchByNodeID( $nodeId );
        eZContentObjectTreeNode::removeSubtrees( array( $nodeId ), true );
        eZContentObject::clearCache();
        $this->assertNull( expLayoutsImageNode::resolve( $nodeId ) );
        $values = $this->values( 'expLayoutsImageBlockHandler', array( 'image_node' => (string)$nodeId, 'image_url' => '/fallback.png' ) );
        $this->assertSame( '/fallback.png', $values['image_url'] );
    }
}
