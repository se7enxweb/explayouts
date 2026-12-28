<?php
$Module = array( 'name' => 'explayouts',
                 'variable_params' => true );

$ViewList = array();

$ViewList['dashboard'] = array(
    'script' => 'dashboard.php',
    'functions' => array( 'read' ),
    'default_navigation_part' => 'ezexplayoutsuinavigationpart',
    'params' => array()
);

$ViewList['setup'] = array(
    'script' => 'setup.php',
    'functions' => array( 'edit' ),
    'default_navigation_part' => 'ezexplayoutsuinavigationpart',
    'params' => array()
);

$ViewList['template_editor'] = array(
    'script' => 'template_editor.php',
    'functions' => array( 'read', 'edit' ),
    'default_navigation_part' => 'ezexplayoutsuinavigationpart',
    'params' => array( 'FilePath' )
);

$ViewList['layout_list'] = array(
    'script' => 'layout_list.php',
    'functions' => array( 'read' ),
    'default_navigation_part' => 'ezexplayoutsuinavigationpart',
    'params' => array()
);

$ViewList['layout_edit'] = array(
    'script' => 'layout_edit.php',
    'functions' => array( 'edit' ),
    'default_navigation_part' => 'ezexplayoutsuinavigationpart',
    'params' => array( 'LayoutID' )
);

$ViewList['layout_preview'] = array(
    'script' => 'preview.php',
    'functions' => array( 'read' ),
    'default_navigation_part' => 'ezexplayoutsuinavigationpart',
    'params' => array( 'LayoutID', 'Status' ),
    'unordered_params' => array( 'language' => 'Language', 'version' => 'Version' )
);

$ViewList['layout_history'] = array(
    'script' => 'layout_history.php',
    'functions' => array( 'read' ),
    'default_navigation_part' => 'ezexplayoutsuinavigationpart',
    'params' => array( 'LayoutID' )
);

$ViewList['block_edit'] = array(
    'script' => 'block_edit.php',
    'functions' => array( 'edit' ),
    'default_navigation_part' => 'ezexplayoutsuinavigationpart',
    'params' => array( 'BlockID' ),
    'unordered_params' => array( 'language' => 'Language' )
);

$ViewList['rule_list'] = array(
    'script' => 'rule_list.php',
    'functions' => array( 'read' ),
    'default_navigation_part' => 'ezexplayoutsuinavigationpart',
    'params' => array()
);

$ViewList['rule_edit'] = array(
    'script' => 'rule_edit.php',
    'functions' => array( 'edit' ),
    'default_navigation_part' => 'ezexplayoutsuinavigationpart',
    'params' => array( 'RuleID' )
);

// Wakes the check for layout changes of other servers (expLayoutsServerSync), which every request makes. Open to all by
// [RoleSettings] PolicyOmitList; the answer is always the same.
$ViewList['check_changes'] = array(
    'script' => 'check_changes.php',
    'functions' => array( 'read' ),
    'params' => array()
);

$FunctionList = array();
$FunctionList['read'] = array();
// Optional: limits editing to the content languages named (see expLayoutsLanguageAccess in explayouts).
$FunctionList['edit'] = array( 'Language' => array(
    'name' => 'Language',
    'values' => array(),
    'class' => 'eZContentLanguage',
    'function' => 'fetchLimitationList',
    'parameter' => array( false )
) );
