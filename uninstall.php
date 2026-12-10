<?php
/**
 * Deleting the plugin deletes nobody (SPEC §10).
 *
 * What goes: the plugin's own working data, and nothing else.  Every option
 * it made (each file lists its own; labmates_own_options() gathers them),
 * among them the import's memory of who was brought in from Team Members
 * and the key that memory is kept with, and its scheduled events.
 *
 * What stays, and why: every person, section and photograph, every
 * agreement record, and the plain copy in every page.  The people are the
 * site's content, not the plugin's; the copy is what keeps a page readable
 * without the plugin; and a lab that installs it again finds everyone as
 * they were.  To delete people too, delete them for good under People
 * before deleting the plugin.
 *
 * With the memory gone, an import run after installing again treats Team
 * Members as never brought in: anyone deleted for good here and still in
 * the old team would be brought in again.
 *
 * @package Labmates
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'model', 'copy', 'own-page', 'bring-in', 'elsewhere' ) as $labmates_file ) {
	require_once __DIR__ . "/includes/$labmates_file.php";
}
array_map( 'delete_option', labmates_own_options() );
array_map( 'wp_clear_scheduled_hook', labmates_own_events() );
