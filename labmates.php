<?php
/**
 * Plugin Name:       Labmates
 * Description:       A research group's people page: people, sections, alumni, and one block that shows them.
 * Version:           0.2.3
 * Requires at least: 7.0
 * Requires PHP:      8.1
 * Author:            Labmates contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       labmates
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

const LABMATES_VERSION = '0.2.3';

require_once __DIR__ . '/includes/model.php';
require_once __DIR__ . '/includes/class-labmates-people-controller.php';
require_once __DIR__ . '/includes/class-labmates-sections-controller.php';
require_once __DIR__ . '/includes/roster.php';
require_once __DIR__ . '/includes/draw.php';
require_once __DIR__ . '/includes/copy.php';
require_once __DIR__ . '/includes/read.php';
require_once __DIR__ . '/includes/photo.php';
require_once __DIR__ . '/includes/unfinished.php';
require_once __DIR__ . '/includes/photo-access.php';
require_once __DIR__ . '/includes/image-metadata.php';
require_once __DIR__ . '/includes/agreement.php';
require_once __DIR__ . '/includes/editing.php';
require_once __DIR__ . '/includes/own-page.php';
require_once __DIR__ . '/includes/people-screen.php';
require_once __DIR__ . '/includes/teachpress.php';
require_once __DIR__ . '/includes/papers.php';
require_once __DIR__ . '/includes/papers-block.php';
require_once __DIR__ . '/includes/team-members.php';
require_once __DIR__ . '/includes/import.php';
require_once __DIR__ . '/includes/from-copy.php';
require_once __DIR__ . '/includes/elsewhere.php';
require_once __DIR__ . '/includes/personal-data.php';

add_action( 'init', 'labmates_register_model' );
add_action( 'init', 'labmates_seed_sections', 20 );
add_action( 'init', 'labmates_register_block' );
labmates_watch_for_changes();
labmates_watch_photos();
labmates_watch_unfinished();
labmates_watch_photo_access();
labmates_watch_image_metadata();
labmates_register_editing();
labmates_watch_own_page();
labmates_watch_people_screen();
labmates_watch_papers();
labmates_watch_papers_block();
labmates_watch_elsewhere();
labmates_watch_personal_data();
add_action( 'rest_api_init', 'labmates_register_import_route' );
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/includes/commands.php';
	labmates_register_commands();
}
register_activation_hook( __FILE__, 'labmates_activate' );
register_deactivation_hook( __FILE__, 'labmates_deactivate' );
