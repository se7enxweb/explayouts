<?php
/**
 * The order of the topic query (expLayoutsDynamicCollection::contentByTopicSort), without the kernel.
 *
 * Run directly with:
 *   php tests/explayoutstopicsorttest.php
 *
 *  TS-01 - sort_direction "ascending" gives the oldest first; "descending", nothing or an unknown word the newest
 *  TS-02 - sort_type picks the column; an unknown type is the publication date, never part of the SQL
 */

require_once dirname( __DIR__ ) . '/classes/explayoutsdynamiccollection.php';

$failures = 0;
foreach ( array(
    'TS-01 ascending'         => array( array( 'sort_type' => 'date_published', 'sort_direction' => 'ascending' ), array( 'published', true ) ),
    'TS-01 descending'        => array( array( 'sort_type' => 'date_published', 'sort_direction' => 'descending' ), array( 'published', false ) ),
    'TS-01 nothing set'       => array( array(), array( 'published', false ) ),
    'TS-01 unknown direction' => array( array( 'sort_direction' => 'sideways' ), array( 'published', false ) ),
    'TS-02 modified'          => array( array( 'sort_type' => 'date_modified' ), array( 'modified', false ) ),
    'TS-02 name, ascending'   => array( array( 'sort_type' => 'content_name', 'sort_direction' => 'ascending' ), array( 'name', true ) ),
    'TS-02 unknown type'      => array( array( 'sort_type' => 'id; DROP TABLE x' ), array( 'published', false ) ),
) as $label => $case )
{
    $ok = expLayoutsDynamicCollection::contentByTopicSort( $case[0] ) === $case[1];
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $label\n";
    if ( !$ok )
        $failures++;
}
exit( $failures ? 1 : 0 );
