{ezscript_require( 'explayouts_admin.js' )}
<div class="context-block">
    <div class="box-header"><h1 class="context-title">{'History of %layout'|i18n( 'explayouts/history',, hash( '%layout', $layout.name ) )|wash}</h1></div>
    <div class="box-ml">
        {if $message}<div class="message-feedback">{$message|wash}</div>{/if}
        {if $error}<div class="message-error">{$error|wash}</div>{/if}
        {if $available|not}<div class="message-warning">{'The database of the layouts has no place for old versions yet: its update has not run.'|i18n( 'explayouts/history' )}</div>{/if}
        <p>{if $keep|gt( 0 )}{'Publishing keeps the version it replaces. The newest %count are kept.'|i18n( 'explayouts/history',, hash( '%count', $keep ) )}{else}{'No old versions are kept (explayouts.ini [HistorySettings] KeepVersions).'|i18n( 'explayouts/history' )}{/if}
        {if $draft}<a href={concat( 'explayouts_ui_api/app#layout/', $draft.id, '/edit' )|ezurl}>{'Edit draft'|i18n( 'explayouts/history' )}</a>{/if}</p>
        <table class="list" cellspacing="0">
            <tr>
                <th>{'Version'|i18n( 'explayouts/history' )}</th>
                <th>{'Name'|i18n( 'explayouts/history' )}</th>
                <th>{'Published'|i18n( 'explayouts/history' )}</th>
                <th>{'Replaced'|i18n( 'explayouts/history' )}</th>
                <th>&nbsp;</th>
            </tr>
            {if $draft}
                <tr>
                    <td>{'Draft'|i18n( 'explayouts/history' )}</td>
                    <td>{$draft.name|wash}</td>
                    <td></td>
                    <td></td>
                    <td><a href={concat( 'explayouts/layout_preview/', $draft.id, '/1' )|ezurl} target="_blank">{'View'|i18n( 'explayouts/history' )}</a></td>
                </tr>
            {/if}
            {if $published}
                <tr>
                    <td>{'Published'|i18n( 'explayouts/history' )}</td>
                    <td>{$published.name|wash}</td>
                    <td>{$published.modified|l10n( 'shortdatetime' )}</td>
                    <td></td>
                    <td><a href={concat( 'explayouts/layout_preview/', $published.id, '/2' )|ezurl} target="_blank">{'View'|i18n( 'explayouts/history' )}</a></td>
                </tr>
            {/if}
            {foreach $versions as $version}
                <tr>
                    <td>{$version.version|wash}</td>
                    <td>{$version.name|wash}</td>
                    <td>{$version.published|l10n( 'shortdatetime' )}</td>
                    <td>{$version.archived|l10n( 'shortdatetime' )}</td>
                    <td>
                        <a href={concat( $preview_url, $version.version )|ezurl} target="_blank">{'View'|i18n( 'explayouts/history' )}</a>
                        {if $can_restore}<form method="post" action={concat( 'explayouts/layout_history/', $layout.id )|ezurl} class="expl-inline-form"><input type="hidden" name="Version" value="{$version.version|wash}" /><button type="submit" name="RestoreVersion" class="button" data-explayouts-confirm="{if $draft}{'Replace the current draft with version %version? The changes of the draft are lost.'|i18n( 'explayouts/history',, hash( '%version', $version.version ) )|wash}{else}{'Make version %version the draft of this layout?'|i18n( 'explayouts/history',, hash( '%version', $version.version ) )|wash}{/if}">{'Restore as draft'|i18n( 'explayouts/history' )}</button></form>{/if}
                    </td>
                </tr>
            {/foreach}
        </table>
        {if and( $available, count( $versions )|eq( 0 ) )}<p>{'There are no old versions yet.'|i18n( 'explayouts/history' )}</p>{/if}
    </div>
</div>
