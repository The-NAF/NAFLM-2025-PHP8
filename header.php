<?php

// PHP 8 removed the "magic quotes" functions outright (they were already
// permanently non-functional/always-off since PHP 5.4). Rather than editing
// every one of the ~20 call sites across the codebase, shim them here once so
// they keep behaving exactly as they always have on every supported PHP version.
if (!function_exists('get_magic_quotes_gpc')) {
    function get_magic_quotes_gpc() { return false; }
}
if (!function_exists('get_magic_quotes_runtime')) {
    function get_magic_quotes_runtime() { return false; }
}
if (!function_exists('set_magic_quotes_runtime')) {
    function set_magic_quotes_runtime($new_setting) { return false; }
}
// Also removed in PHP 8: only reachable if jpgraph's LANGUAGE_CYRILLIC is
// enabled, which NAFLM never does, but shimmed for safety since it's free.
if (!function_exists('convert_cyr_string')) {
    function convert_cyr_string($str, $from, $to) { return $str; }
}

// Startup checks
if (version_compare(PHP_VERSION, '8.4.0') == -1)
    die('NAFLM requires PHP version 8.4.0, you are running version '.PHP_VERSION);
if (strtolower($iniRG = ini_get('register_globals')) == 'on' || $iniRG == 1)
    die('NAFLM requires the PHP configuration directive <i>register_globals</i> set <b>off</b> in the <i>php.ini</i> configuration file. Please contact your web host.');
if (!defined('T_NO_STARTUP') && file_exists('install.php'))
    die('Please remove <i>install.php</i> before using NAFLM.');

// Error reporting
// error_reporting(E_ALL);
// E_STRICT has been folded into E_ALL since PHP 5.4, and PHP 8.4 deprecated referencing the
// constant at all - E_ALL alone already covers everything it used to.
error_reporting(E_ALL & ~E_DEPRECATED);
session_start();

// CSRF protection: every session gets one random token, generated once and kept in
// $_SESSION for the life of the session. It's exposed to every page as the JS global
// window.NAFLM_CSRF_TOKEN (see HTMLOUT::frame_begin() in lib/class_htmlout.php) and
// auto-injected into every real <form method="post"> by injectCsrfToken() in
// lib/misc_functions.js (called from HTMLOUT::frame_end(), after the page's own
// content - including any forms - has already been rendered). The small number of
// raw fetch()/$.ajax() POST calls that don't go through a real <form> element read
// window.NAFLM_CSRF_TOKEN directly and add it to their own payload - see
// lib/class_random_skills.php, lib/class_random_stat.php, admin/admin_schedule.php's
// verifyTeam(), and js/app/ViewModel/Common/PageViewModel.js's
// updatePlayerName()/updatePlayerNumber().
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
define('CSRF_TOKEN', $_SESSION['csrf_token']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrfToken = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!is_string($submittedCsrfToken) || !hash_equals($_SESSION['csrf_token'], $submittedCsrfToken)) {
        http_response_code(403);
        die('Security check failed (missing or expired security token). Please go back, reload the page, and try again.');
    }
}

/*********************
 *   General
 *********************/
define('OBBLM_VERSION', '1.1 SVN');
$credits = array(	'Pierluigi Masia',
					'Mag Merli',
					'Lars Scharrenberg',
					'Tim Haini',
					'Daniel Straalman',
					'Juergen Unfried',
					'Sune Radich Christensen',
					'Michael Bielec',
					'Grégory Romé',
					'Goiz Ruiz de Gopegui',
					'Ryan Williams',
					'Ian Williams');
define('NAFLM_VERSION', '2025.7.1');
define('NAFLM_BUILD_DATE', '22nd September 2026');
define('CONTENT_VERSION', 'Blood Bowl 2025 - Third Season');
define('CONTENT_DETAIL', 'Blood Bowl 2025 and up to and including Spike! #22');
define('CONTENT_DATE', 'September 2026 (PHP 8.4)');
$naflmcredits = array(	
						'Val Catella',
						'Anthony Baez',
						'byrnesvictim',
						'Craig Fleming',
						'dannyuk1982',
						'Derek Hall',
						'doubleskulls',
						'drd0dger',	
						'hutchinsfary',
						'juergen69',
						'kossy',
						'mfranchetti',
						'rythos42',
						'Shteve0',
						'snotlingorc',
						'thefloppy1',
						'vanhu42',
						'williamleonard (funnyfingers)',
						'mol3earth'
					  );
define('MAX_RECENT_GAMES', 30); // This limits the number of rows shown in the "recent/upcoming games" tables.
define('MAX_TNEWS', 3); // This number of entries are shown on the team news board.
define('DOC_URL', 'http://github.com/nicholasmr/obblm/wiki');
define('DOC_URL_GUIDE', 'NAFLM_2025_Coach_and_Administrator_Guide.pdf');
define('DOC_URL_CUSTOM', 'http://github.com/nicholasmr/obblm/wiki/Customization');

/*********************
 *   Node and object types.
 *********************/
// DO NOT CHANGE THESE EVER!!!
define('T_OBJ_PLAYER',  1);
define('T_OBJ_TEAM',    2);
define('T_OBJ_COACH',   3);

define('T_OBJ_RACE',   4);
define('T_OBJ_STAR',   5);

define('T_OBJ_FORMAT', 6);

define('T_NODE_MATCH',      11);
define('T_NODE_TOURNAMENT', 12);
define('T_NODE_DIVISION',   13);
define('T_NODE_LEAGUE',     14);

/*********************
 *   Images
 *********************/
define('IMG', 'images');
define('RACE_ICONS', IMG.'/race_icons');
define('PLAYER_ICONS', IMG.'/player_icons');

/*********************
 *   HTML BOX types
 *********************/
define('T_HTMLBOX_INFO',  1);
define('T_HTMLBOX_COACH', 2);
define('T_HTMLBOX_ADMIN', 3);
define('T_HTMLBOX_STATS', 4);
define('T_HTMLBOX_MATCH', 5);

/********************
 *  Dependencies
 ********************/
// General OBBLM routines and data structures.
# General settings
require_once('lib/settings_default.php'); 			# Defaults
require_once('settings.php');             			# Overrides
require_once('localsettings/settings_none.php'); 	# Defaults. Overrides are league dependant and are not loaded here - see setupGlobalVars()
# Load game data --- Module settings might depend on game data, so we include it first
require_once('lib/game_data_bb2025.php'); # GAME_DATA_BB2025 MUST be loaded.
# Module settings
require_once('lib/settings_modules_default.php'); 	# Defaults
require_once('settings_modules.php');             	# Overrides
require_once('settings_css.php');

// OBBLM libraries.
require_once('lib/class_settings.php');
require_once('lib/mysql.php');
require_once('lib/misc_functions.php');
require_once('lib/class_email.php');
require_once('lib/class_sqltriggers.php');
require_once('lib/class_match.php');
require_once('lib/class_tournament.php');
require_once('lib/class_division.php');
require_once('lib/class_league.php');
require_once('lib/class_player.php');
require_once('lib/class_starmerc.php');
require_once('lib/class_team.php');
require_once('lib/class_coach.php');
require_once('lib/class_race.php');
require_once('lib/class_stats.php');
require_once('lib/class_text.php');
require_once('lib/class_rrobin.php');
require_once('lib/class_module.php');
require_once('lib/class_tablehandler.php');
require_once('lib/class_image.php');
require_once('lib/class_translations.php');
require_once('lib/class_objevent.php');
require_once('lib/class_filemanager.php');

// External libraries.
require_once('lib/class_arraytojs.php');

// HTML interface routines.
require_once('sections.php'); # Main file. Some of the subroutines in this file are quite large and are therefore split into the files below.
require_once('admin/admin.php');
require_once('lib/class_htmlout.php');
require_once('lib/class_coach_htmlout.php');
require_once('lib/class_team_htmlout.php');
require_once('lib/class_player_htmlout.php');
require_once('lib/class_starmerc_htmlout.php');
require_once('lib/class_race_htmlout.php');
require_once('lib/class_match_htmlout.php');

/********************
 *   Final setup
 ********************/
if (!is_writable(IMG)) {
    die('NAFLM needs to be able to write to the <i>images</i> directory in order to work properly. Please check the directory permissions.');
}
sortgamedata(); # Game data files are unsorted, make them pretty for display purposes.

/********************
 *   Globals/Startup
 ********************/
if (defined('T_NO_STARTUP')) {
    Coach::logout();
    require_once('modules/modsheader.php'); # Registration of modules.
} else {
    $conn = mysql_up(defined('T_NO_TBL_CHK') ? !T_NO_TBL_CHK : true); # MySQL connect.
    setupGlobalVars(T_SETUP_GLOBAL_VARS__COMMON);
    
    // Apply league-specific inducement cost overrides
    if (isset($rules['prayer_cost']) && $rules['prayer_cost'] > 0) {
        if (isset($inducements['Prayers to Nuffle'])) {
            $inducements['Prayers to Nuffle']['cost'] = $rules['prayer_cost'];
            $inducements['Prayers to Nuffle']['reduced_cost'] = $rules['prayer_cost'];
        }
    }
	
	// Apply mega star tax to all mega stars
    if (isset($rules['megastar_tax']) && $rules['megastar_tax'] > 0) {
        foreach ($stars as $starName => &$starData) {
            if (isset($starData['megastar']) && $starData['megastar'] == 1) {
                $starData['cost'] += $rules['megastar_tax'];
            }
        }
        unset($starData); // Break reference
    }
    
    require_once('modules/modsheader.php'); # Registration of modules.
    setupGlobalVars(T_SETUP_GLOBAL_VARS__POST_LOAD_MODULES);
	
	/******************************
	   Translate skills globally
	******************************/
	global $lng;
	$lng->TranslateSkills();
}