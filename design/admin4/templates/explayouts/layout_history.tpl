{* admin4: the replaced versions of a layout (explayouts/layout_history/<LayoutID>). Same form and button names as
   design/admin's template. *}
{ezcss_require( 'explayouts_admin4.css' )}
{ezscript_require( 'explayouts_admin4.js' )}
<div class="context-block a4-page explayouts-a4">
<div class="box-header"><div class="box-ml">
<h1 class="context-title">{'History of %layout'|i18n( 'explayouts/history',, hash( '%layout', $layout.name ) )|wash}</h1>
</div></div>
<div class="box-bc"><div class="box-ml"><div class="box-content">
{if $message}<div class="a4-notice is-ok" role="status">{$message|wash}</div>{/if}
{if $error}<div class="a4-notice is-bad" role="alert">{$error|wash}</div>{/if}
{if $available|not}<div class="a4-notice is-warn" role="alert">{'The database of the layouts has no place for old versions yet: its update has not run.'|i18n( 'explayouts/history' )}</div>{/if}
<div class="a4-toolbar">
    <p class="a4-meta">{if $keep|gt( 0 )}{'Publishing keeps the version it replaces. The newest %count are kept.'|i18n( 'explayouts/history',, hash( '%count', $keep ) )}{else}{'No old versions are kept (explayouts.ini [HistorySettings] KeepVersions).'|i18n( 'explayouts/history' )}{/if}</p>
    <div class="a4-actions">
        {if $draft}<a class="a4-btn" href={concat( 'explayouts_ui_api/app#layout/', $draft.id, '/edit' )|ezurl}><span class="a4-icon a4-bi-pencil" aria-hidden="true"></span>{'Edit draft'|i18n( 'explayouts/history' )}</a>{/if}
    </div>
</div>
<div class="a4-table-wrap"><table class="a4-table">
    <thead><tr><th scope="col" class="a4-num">{'Version'|i18n( 'explayouts/history' )}</th><th scope="col">{'Name'|i18n( 'explayouts/history' )}</th><th scope="col">{'Published'|i18n( 'explayouts/history' )}</th><th scope="col">{'Replaced'|i18n( 'explayouts/history' )}</th><th scope="col"><span class="a4-sr-only">{'Actions'|i18n( 'explayouts/history' )}</span></th></tr></thead>
    <tbody>
    {if $draft}
    <tr>
        <td class="a4-num"><span class="a4-badge is-warn">{'Draft'|i18n( 'explayouts/history' )}</span></td>
        <td>{$draft.name|wash}</td>
        <td></td>
        <td></td>
        <td class="a4-end"><div class="a4-actions"><a class="a4-btn a4-btn-small a4-btn-ghost" href={concat( 'explayouts/layout_preview/', $draft.id, '/1' )|ezurl} target="_blank"><span class="a4-icon a4-bi-eye" aria-hidden="true"></span>{'View'|i18n( 'explayouts/history' )}</a></div></td>
    </tr>
    {/if}
    {if $published}
    <tr>
        <td class="a4-num"><span class="a4-badge is-ok">{'Published'|i18n( 'explayouts/history' )}</span></td>
        <td>{$published.name|wash}</td>
        <td class="a4-nowrap">{$published.modified|l10n( 'shortdatetime' )}</td>
        <td></td>
        <td class="a4-end"><div class="a4-actions"><a class="a4-btn a4-btn-small a4-btn-ghost" href={concat( 'explayouts/layout_preview/', $published.id, '/2' )|ezurl} target="_blank"><span class="a4-icon a4-bi-eye" aria-hidden="true"></span>{'View'|i18n( 'explayouts/history' )}</a></div></td>
    </tr>
    {/if}
    {foreach $versions as $version}
    <tr>
        <td class="a4-num">{$version.version|wash}</td>
        <td>{$version.name|wash}</td>
        <td class="a4-nowrap">{$version.published|l10n( 'shortdatetime' )}</td>
        <td class="a4-nowrap">{$version.archived|l10n( 'shortdatetime' )}</td>
        <td class="a4-end"><div class="a4-actions">
            <a class="a4-btn a4-btn-small a4-btn-ghost" href={concat( $preview_url, $version.version )|ezurl} target="_blank"><span class="a4-icon a4-bi-eye" aria-hidden="true"></span>{'View'|i18n( 'explayouts/history' )}</a>
            {if $can_restore}<form method="post" action={concat( 'explayouts/layout_history/', $layout.id )|ezurl} class="explayouts-a4-inline-form" data-explayouts-confirm="{if $draft}{'Replace the current draft with version %version? The changes of the draft are lost.'|i18n( 'explayouts/history',, hash( '%version', $version.version ) )|wash}{else}{'Make version %version the draft of this layout?'|i18n( 'explayouts/history',, hash( '%version', $version.version ) )|wash}{/if}"><input type="hidden" name="Version" value="{$version.version|wash}" /><button type="submit" name="RestoreVersion" class="a4-btn a4-btn-small"><span class="a4-icon a4-bi-arrow-counterclockwise" aria-hidden="true"></span>{'Restore as draft'|i18n( 'explayouts/history' )}</button></form>{/if}
        </div></td>
    </tr>
    {/foreach}
    </tbody>
</table></div>
{if and( $available, count( $versions )|eq( 0 ) )}<p class="a4-empty">{'There are no old versions yet.'|i18n( 'explayouts/history' )}</p>{/if}
</div></div></div>
</div>
