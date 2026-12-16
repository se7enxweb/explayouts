<?php
/**
 * The optional Language limitation of the three layout edit policies (explayouts/edit, explayouts_ui/edit,
 * explayouts_ui_api/edit). Every language right of the layouts is decided here and nowhere else.
 *
 * - A policy without the limitation allows every language, as before the limitation existed.
 * - With the limitation, a change in a language needs a policy whose Language values name exactly that locale (as the
 *   site stores it, case included) and the locale must be a content language of the site. An empty, unknown or
 *   differently written code is refused.
 * - A change that belongs to no single language (settings, rules, templates, imports, new layouts) needs a policy
 *   without the limitation.
 * - A change of the structure of a layout (blocks, zones, parameters, collections, publishing) is a change in its main
 *   language. For a published layout that has a draft, the draft's main language counts: that is what is edited, and
 *   it differs from the published one after a change of the main language.
 * - Several policies: one that allows the change is enough. Limitations of a role assignment (section, subtree) are
 *   not about languages and leave a policy's languages open.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsLanguageAccess
{
    const LIMITATION = 'Language';

    /** The policy limitation as the module.php files declare it; values are the site's content languages by locale. */
    public static function limitationDefinition(): array
    {
        return array(
            'name' => self::LIMITATION,
            'values' => array(),
            'class' => 'eZContentLanguage',
            'function' => 'fetchLimitationList',
            'parameter' => array( false ),
        );
    }

    /**
     * Whether the user may make a change in $language through $module's edit policy.
     *
     * @param string $module 'explayouts', 'explayouts_ui' or 'explayouts_ui_api'
     * @param string|null $language a locale; null or '' for a change that belongs to no single language
     * @param eZUser|null $user the current user when null
     */
    public static function canEdit( string $module, ?string $language, $user = null ): bool
    {
        return self::allows( self::editAccess( $module, $user ), $language );
    }

    /**
     * Whether the user may change the structure of $layout (a change in the main language of what is edited). Without
     * a layout (not found) the change belongs to no single language.
     */
    public static function canEditLayout( string $module, $layout, $user = null ): bool
    {
        $access = self::editAccess( $module, $user );
        if ( self::accessWord( $access ) !== 'limited' || !is_object( $layout ) )
            return self::allows( $access, null );
        return self::allows( $access, self::structureLanguageOf( $layout ) );
    }

    /**
     * Whether the user may change the layout row $layout itself (a block of it: its view type, parameters, collection):
     * a change in the main language of that row. Unlike canEditLayout() a draft of a published layout does not count
     * here, because a write that is addressed to this row never reaches the draft.
     */
    public static function canEditRow( string $module, $layout, $user = null ): bool
    {
        $access = self::editAccess( $module, $user );
        if ( self::accessWord( $access ) !== 'limited' || !is_object( $layout ) )
            return self::allows( $access, null );
        return self::allows( $access, (string)$layout->mainLanguageCode() );
    }

    /** Whether the user has $module's edit policy at all, in any language. */
    public static function hasEditPolicy( string $module, $user = null ): bool
    {
        return self::accessWord( self::editAccess( $module, $user ) ) !== 'no';
    }

    /**
     * The languages the user may make changes in through $module's edit policy: null for every language (no
     * limitation), else the locales of the site's content languages the limitation names, in the site's order
     * (empty without the policy).
     */
    public static function editableLanguages( string $module, $user = null ): ?array
    {
        $access = self::editAccess( $module, $user );
        $word = self::accessWord( $access );
        if ( $word === 'yes' )
            return null;
        if ( $word === 'no' )
            return array();

        $named = array();
        foreach ( self::policies( $access ) as $limitations )
        {
            if ( !array_key_exists( self::LIMITATION, $limitations ) )
                return null;
            foreach ( (array)$limitations[self::LIMITATION] as $value )
            {
                if ( is_string( $value ) )
                    $named[$value] = true;
            }
        }
        $editable = array();
        foreach ( self::siteLocales() as $locale )
        {
            if ( isset( $named[$locale] ) )
                $editable[] = $locale;
        }
        return $editable;
    }

    /**
     * The decision on an answer of eZUser::hasAccessTo(): 'yes' allows every language, 'no' none, 'limited' what one
     * of the policies allows (see the class comment).
     *
     * @param array|bool $access
     */
    public static function allows( $access, ?string $language ): bool
    {
        $word = self::accessWord( $access );
        if ( $word !== 'limited' )
            return $word === 'yes';

        $language = $language === null ? '' : $language;
        $isSiteLanguage = null;
        foreach ( self::policies( $access ) as $limitations )
        {
            if ( !array_key_exists( self::LIMITATION, $limitations ) )
                return true;
            if ( $language === '' )
                continue;
            $values = array_filter( (array)$limitations[self::LIMITATION], 'is_string' );
            if ( !in_array( $language, $values, true ) )
                continue;
            if ( $isSiteLanguage === null )
                $isSiteLanguage = in_array( $language, self::siteLocales(), true );
            if ( $isSiteLanguage )
                return true;
        }
        return false;
    }

    /**
     * The language a change of the structure of $layout is made in: the main language of its draft when $layout is
     * not a draft and has one, else its own main language.
     */
    public static function structureLanguageOf( $layout ): string
    {
        if ( (int)$layout->attribute( 'status' ) !== 1 )
        {
            $identifier = (string)$layout->attribute( 'identifier' );
            $draft = $identifier !== '' ? expLayoutsLayout::fetchByIdentifier( $identifier, 1 ) : null;
            if ( $draft instanceof expLayoutsLayout )
                $layout = $draft;
        }
        return (string)$layout->mainLanguageCode();
    }

    /** @return array|bool the answer of hasAccessTo( $module, 'edit' ) */
    protected static function editAccess( string $module, $user )
    {
        if ( $user === null )
            $user = eZUser::currentUser();
        if ( !is_object( $user ) )
            return array( 'accessWord' => 'no' );
        return $user->hasAccessTo( $module, 'edit' );
    }

    /** 'yes', 'no' or 'limited'; anything else counts as 'no'. */
    protected static function accessWord( $access ): string
    {
        if ( $access === true )
            return 'yes';
        if ( !is_array( $access ) || !isset( $access['accessWord'] ) )
            return 'no';
        $word = $access['accessWord'];
        return in_array( $word, array( 'yes', 'limited' ), true ) ? $word : 'no';
    }

    /** The limitations of each policy of a 'limited' answer; a policy that is no list of limitations is left out. */
    protected static function policies( $access ): array
    {
        if ( !is_array( $access ) || !isset( $access['policies'] ) || !is_array( $access['policies'] ) )
            return array();
        return array_values( array_filter( $access['policies'], 'is_array' ) );
    }

    /** @return string[] the locales of the site's content languages */
    protected static function siteLocales(): array
    {
        $locales = array();
        foreach ( eZContentLanguage::fetchList() as $language )
            $locales[] = (string)$language->attribute( 'locale' );
        return $locales;
    }
}
