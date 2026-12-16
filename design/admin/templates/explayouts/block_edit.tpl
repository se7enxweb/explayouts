<div class="context-block">
    <div class="box-header"><h1 class="context-title">{'Edit block'|i18n( 'design/admin/explayouts/block_edit' )}</h1></div>
    <div class="box-ml">
        {if $message}<div class="message-feedback">{$message|wash}</div>{/if}
        {if $error}<div class="message-error">{$error|wash}</div>{/if}

        {if count( $languages )}
        <p>
            {foreach $languages as $l}
                {if $l.is_current}<strong>{$l.language|wash}</strong>{elseif $l.editable}<a href={$l.url|ezurl}>{$l.language|wash}</a>{else}{$l.language|wash}{/if}
                ({if $l.is_main}{'Main language'|i18n( 'design/admin/explayouts/block_edit' )}{elseif eq( $l.status, 'complete' )}{'Complete'|i18n( 'design/admin/explayouts/block_edit' )}{elseif eq( $l.status, 'outdated' )}{'Outdated'|i18n( 'design/admin/explayouts/block_edit' )}{else}{'Missing'|i18n( 'design/admin/explayouts/block_edit' )}{/if}){delimiter} | {/delimiter}
            {/foreach}
        </p>
        {/if}

        {if $translating}
        <form method="post" action={$form_url|ezurl}>
            <input type="submit" name="SaveTranslation" value="{'Save translation'|i18n( 'design/admin/explayouts/block_edit' )}" hidden="hidden" />
            <p>{'Only the translatable texts are shown. Blocks, view types and other settings are changed in the main language.'|i18n( 'design/admin/explayouts/block_edit' )}</p>
            {if count( $translation_fields )|eq( 0 )}
                <p>{'This block has no translatable texts.'|i18n( 'design/admin/explayouts/block_edit' )}</p>
            {/if}
            {foreach $translation_fields as $field}
                <h3>{$field.label|wash}
                    ({if eq( $field.status, 'complete' )}{'Complete'|i18n( 'design/admin/explayouts/block_edit' )}{elseif eq( $field.status, 'outdated' )}{'Outdated'|i18n( 'design/admin/explayouts/block_edit' )}{elseif eq( $field.status, 'missing' )}{'Missing'|i18n( 'design/admin/explayouts/block_edit' )}{else}-{/if})</h3>
                {if $field.is_list}
                    {foreach $field.main as $index => $mainText}
                        <p>{$mainText|wash}<br/>
                        <input type="text" name="Translation[{$field.name|wash}][]" value="{$field.value[$index]|wash}" size="60" /></p>
                    {/foreach}
                {else}
                    <p>{'Main text'|i18n( 'design/admin/explayouts/block_edit' )}: {$field.main|wash|nl2br}</p>
                    {if eq( $field.type, 'textarea' )}
                        <textarea name="Translation[{$field.name|wash}]" rows="8" cols="80">{$field.value|wash}</textarea>
                    {else}
                        <input type="text" name="Translation[{$field.name|wash}]" value="{$field.value|wash}" size="60" />
                    {/if}
                {/if}
                {if eq( $field.status, 'outdated' )}
                    <button type="submit" name="ConfirmTranslation" value="{$field.name|wash}" class="button">{'Confirm'|i18n( 'design/admin/explayouts/block_edit' )}</button>
                {/if}
                <br/><br/>
            {/foreach}
            {if count( $translation_fields )}<input class="defaultbutton" type="submit" name="SaveTranslation" value="{'Save translation'|i18n( 'design/admin/explayouts/block_edit' )}" />{/if}
            <a class="button" href={concat('explayouts/layout_edit/',$block.layout_id)|ezurl}>{'Back to layout'|i18n( 'design/admin/explayouts/block_edit' )}</a>
        </form>
        {else}

        <form method="post" action={concat('explayouts/block_edit/',$block.id)|ezurl}>
            <label>{'Name:'|i18n( 'design/admin/explayouts/block_edit' )}</label>
            <input type="text" name="Name" value="{$block.name|wash}" size="60" /><br/><br/>

            <label>{'View type:'|i18n( 'design/admin/explayouts/block_edit' )}</label>
            <select name="ViewType">
                {foreach $view_types as $vt}
                    <option value="{$vt|wash}" {if eq($block.view_type,$vt)}selected="selected"{/if}>{$vt|wash}</option>
                {/foreach}
            </select><br/><br/>

            {* Item view types are an axis of their own: every view type offers all of them (the handler's list and
               ItemViewTypes[] of [BlockDefinition_*]). '' is the view type's own; a stored one the list does not offer
               stays selected, so saving does not change it unasked. *}
            {if or( $item_view_types|count, ne( $block.item_view_type, '' ) )}
            <label>{'Item view type:'|i18n( 'design/admin/explayouts/block_edit' )}</label>
            <select name="ItemViewType">
                <option value=""{if eq( $block.item_view_type, '' )} selected="selected"{/if}>{'Default of the view type'|i18n( 'design/admin/explayouts/block_edit' )}</option>
                {foreach $item_view_types as $ivt => $ivt_label}
                    <option value="{$ivt|wash}"{if eq( $block.item_view_type, $ivt )} selected="selected"{/if}>{$ivt_label|wash}</option>
                {/foreach}
                {if and( ne( $block.item_view_type, '' ), is_set( $item_view_types[$block.item_view_type] )|not )}<option value="{$block.item_view_type|wash}" selected="selected">{$block.item_view_type|wash}</option>{/if}
            </select><br/><br/>
            {/if}

            {foreach $parameters as $name => $definition}
                {def $val=''}
                {if is_set($existing_params[$name])}{set $val=$existing_params[$name]}{/if}
                {if eq($definition.type,'textarea')}
                    <label>{$definition.name|wash}:</label>
                    <textarea name="Parameter_{$name|wash}" rows="10" cols="80">{$val|wash}</textarea>
                {elseif eq($definition.type,'integer')}
                    <label>{$definition.name|wash}:</label>
                    <input type="number" name="Parameter_{$name|wash}" value="{$val|wash}" size="20" />
                {else}
                    <label>{$definition.name|wash}:</label>
                    <input type="text" name="Parameter_{$name|wash}" value="{$val|wash}" size="60" />
                {/if}
                <br/><br/>
            {/foreach}

            {if $has_collection}
                {if $collection}
                    <h3>{'Collection'|i18n( 'design/admin/explayouts/block_edit' )}</h3>
                    <label>{'Type:'|i18n( 'design/admin/explayouts/block_edit' )}</label>
                    <select name="CollectionType">
                        <option value="manual" {if eq($collection.collection_type,'manual')}selected="selected"{/if}>{'Manual'|i18n( 'design/admin/explayouts/block_edit' )}</option>
                        <option value="query" {if eq($collection.collection_type,'query')}selected="selected"{/if}>{'Query-based'|i18n( 'design/admin/explayouts/block_edit' )}</option>
                    </select><br/><br/>

                    <label>{'Offset:'|i18n( 'design/admin/explayouts/block_edit' )}</label>
                    <input type="number" name="CollectionOffset" value="{$collection.offset_value|wash}" size="10" /><br/><br/>

                    <label>{'Limit:'|i18n( 'design/admin/explayouts/block_edit' )}</label>
                    <input type="number" name="CollectionLimit" value="{$collection.limit_value|wash}" size="10" /><br/><br/>
                {else}
                    <input type="hidden" name="CollectionType" value="manual" />
                    <input type="hidden" name="CollectionOffset" value="0" />
                    <input type="hidden" name="CollectionLimit" value="0" />
                {/if}
            {/if}

            <input class="defaultbutton" type="submit" name="SaveBlock" value="{'Save block'|i18n( 'design/admin/explayouts/block_edit' )}" />
            <a class="button" href={concat('explayouts/layout_edit/',$block.layout_id)|ezurl}>{'Back to layout'|i18n( 'design/admin/explayouts/block_edit' )}</a>
        </form>

        {if $has_collection}
            <hr/>
            {if $collection}
                <h3>{'Manual items'|i18n( 'design/admin/explayouts/block_edit' )}</h3>
                {if count($collection_items)}
                    <table class="list" cellspacing="0">
                        <tr><th>{'Node ID'|i18n( 'design/admin/explayouts/block_edit' )}</th><th>{'Position'|i18n( 'design/admin/explayouts/block_edit' )}</th><th>&nbsp;</th></tr>
                        {foreach $collection_items as $item}
                            <tr>
                                <td>{$item.value_id|wash}</td>
                                <td>{$item.position|wash}</td>
                                <td>
                                    <form method="post" action={concat('explayouts/block_edit/',$block.id)|ezurl} class="expl-inline-form">
                                        <input type="hidden" name="CollectionItemID" value="{$item.id|wash}" />
                                        <button type="submit" name="RemoveCollectionItem" class="button">{'Remove'|i18n( 'design/admin/explayouts/block_edit' )}</button>
                                    </form>
                                </td>
                            </tr>
                        {/foreach}
                    </table>
                {else}
                    <p>{'No items yet.'|i18n( 'design/admin/explayouts/block_edit' )}</p>
                {/if}

                <form method="post" action={concat('explayouts/block_edit/',$block.id)|ezurl}>
                    <label>{'Add item by Node ID:'|i18n( 'design/admin/explayouts/block_edit' )}</label>
                    <input type="number" name="CollectionNodeID" value="" size="10" />
                    <button type="submit" name="AddCollectionItem" class="button">{'Add'|i18n( 'design/admin/explayouts/block_edit' )}</button>
                </form>
            {else}
                <p>{'Save the block to create a collection.'|i18n( 'design/admin/explayouts/block_edit' )}</p>
            {/if}
        {/if}
        {/if}
    </div>
</div>
