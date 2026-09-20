<?php

require('header.php'); // Includes and constants.

if (!isset($_GET['type']))
	fatal("Sorry. Don't know what to do. Please specify 'type' via GET.");

switch ($_GET['type'])
{
	/* PDF-roster */
	case 'roster':
		Module::run('PDFroster', array());
		break;
	/* RSS feed */
	case 'rss':
		Module::run('RSSfeed', array());
		break;
	/* Visual stats */
	case 'graph':
		Module::run('SGraph', array($_GET['gtype'], $_GET['id'], false));
		break;
	/* Inducements */
	case 'inducements':
		Module::run('IndcPage', array());
		break;
	/* BOTOCS match import */
	case 'leegmgr':
		Module::run('UPLOAD_BOTOCS', array());
		break;
	/* Team BOTOCS XML export */
	case 'botocsxml':
		Module::run('XML_BOTOCS', array());
		break;
	/* Mem. matches */
	case 'memmatches':
		Module::run('Memmatches', array());
		break;
	/* Register */
	case 'registration':
		Module::run('Registration', array());
		break;
	/* Hall of fame */
	case 'hof':
		Module::run('HOF', array('makeList'));
		break;
	/* Famous Teams */
	case 'famousteams':
		Module::run('FamousTeams', array('makeList'));
		break;
	/* Wanted */
	case 'wanted':
		Module::run('Wanted', array('makeList'));
		break;
	/* Prizes */
	case 'prize':
		Module::run('Prize', array('makeList'));
		break;
	/* Gallery */
	case 'gallery':
		Module::run('Gallery', array());
		break;
	/* Search */
	case 'search':
		Module::run('Search', array());
		break;
	/* League Tables */
	case 'leaguetables':
		Module::run('LeagueTables', array('showTables'));
		break;
	/* Conference */
	case 'conference':
		Module::run('Conference', array('conferenceAdmin'));
		break;
	/* Team Creator */
	case 'teamcreator':
		Module::run('TeamCreator', array('teamCreator'));
		break;
	/* Tournament Team Creator */
	case 'tournamentteam':
		Module::run('TournamentTeam', array('builder'));
		break;
	/* Tournament Team PDF */
	case 'tournamentteam_pdf':
		// Don't use Module::run - call directly
		require_once('modules/tournamentteam/class_tournament_team.php');
		
		if (class_exists('TournamentTeamPDF')) {
			echo "Class found, calling main...<br>";
			TournamentTeamPDF::main(array());
		} else {
			die("TournamentTeamPDF class not found!");
		}
		exit;
		break;
	/* Calculator */
	case 'calculator':
		Module::run('Calculator', array('calculator'));
		break;
	/* League Preferences */
	case 'leaguepref':
		Module::run('LeaguePref', array('showLeaguePreferences'));
		break;
	/* Name autocompletion - AJAX */
	case 'confcomplete':
		$objs = array();
		// SECURITY: $_GET['query'] used to be spliced straight into the LIKE clauses below with
		// no escaping at all, and this whole case has no login check - a completely unauthenticated
		// SQL injection (confirmed live: a UNION SELECT here dumps every coach's name+password
		// hash in one request). Escape it, and escape LIKE's own wildcard chars (%/_) too so a
		// literal search for e.g. "50%" behaves as a literal search rather than an unintended wildcard.
		$queryEsc = mysql_real_escape_string(addcslashes($_GET['query'], '%_'));
		switch ($_GET['obj']) {
			case T_OBJ_COACH:
				$query = "SELECT coach_id AS 'id', name FROM coaches WHERE name LIKE '$queryEsc%' ORDER BY name ASC";
				$result = mysql_query($query);
				while($row = mysql_fetch_assoc($result)) {
					$objs[$row['id']] = $row['name'];
				}
				break;
			case T_OBJ_TEAM:
				$query = "SELECT team_id AS 'id', name FROM teams WHERE name LIKE '%$queryEsc%' ORDER BY name ASC";
				$result = mysql_query($query);
				while($row = mysql_fetch_assoc($result)) {
					$objs[$row['id']] = $row['name'];
				}
				break;
		}
		echo json_encode(array('query' => $_GET['query'], 'suggestions' => array_values($objs), 'data' => array_keys($objs)));
		break;
	/* Team strength compare */
	case 'teamcompare':
		Module::run('TeamCompare', array());
		break;
	/* Cemetery */	
	case 'cemetery':
		if (isset($_GET['tid'])) {
			Module::run('Cemetery', array((int) $_GET['tid']));
		}
		else {
			fatal('Invalid parameter "tid".');
		}
		break;
	/* PDF Match Report */
	case 'pdfmatchreport':
		  $argv = array();
		  if ( isset($_GET['tid1']) && isset($_GET['tid2']) && isset($_GET['mid']) && 
			is_numeric($_GET['tid1']) && is_numeric($_GET['tid2']) && is_numeric($_GET['mid'])) {
			$argv = array((int) $_GET['tid1'], (int) $_GET['tid2'], (int) $_GET['mid']);
		  }
		  Module::run('PDFMatchReport', $argv);
		  break;
	/* Veridy team name - AJAX use */
	case 'verifyteam':
		if (isset($_POST['tname'])) {
			if (get_magic_quotes_gpc()) {
				$_POST['tname'] = stripslashes($_POST['tname']);
			}
			echo is_numeric($tid = get_alt_col('teams', 'name', $_POST['tname'], 'team_id')) ? $tid : '0';
		}
		break;
	/* Name autocompletion - AJAX */
	case 'autocomplete':
		$objs = array();
		// SECURITY: see the identical fix/comment in the 'confcomplete' case above - same
		// unauthenticated SQL injection via $_GET['query'], same fix.
		$queryEsc = mysql_real_escape_string(addcslashes($_GET['query'], '%_'));
		switch ($_GET['obj']) {
			case T_OBJ_COACH:
				$query = "SELECT coach_id AS 'id', name FROM coaches WHERE name LIKE '$queryEsc%' ORDER BY name ASC";
				$result = mysql_query($query);
				while($row = mysql_fetch_assoc($result)) {
					$objs[$row['id']] = $row['name'];
				}
				break;
			case T_OBJ_TEAM:
				$lid = isset($_GET['trid']) ? get_parent_id(T_NODE_TOURNAMENT, (int) $_GET['trid'], T_NODE_LEAGUE) : false;
				$did = ($lid && get_alt_col('leagues', 'lid', $lid, 'tie_teams') == 1) ? get_parent_id(T_NODE_TOURNAMENT, (int) $_GET['trid'], T_NODE_DIVISION) : false;
				$FROM_lid = ($lid) ? "f_lid = $lid AND" : '';
				$FROM_did = ($did) ? "f_did = $did AND" : '';
				$query = "SELECT team_id AS 'id', name, rdy FROM teams WHERE $FROM_lid $FROM_did name LIKE '%$queryEsc%' ORDER BY name ASC";
				$result = mysql_query($query);
				while($row = mysql_fetch_assoc($result)) {
					$objs[$row['id']] = $row['name'];
				}
				break;
		}
		echo json_encode(array('query' => $_GET['query'], 'suggestions' => array_values($objs), 'data' => array_keys($objs)));
		break;
	default:
		// SECURITY: $_GET['type'] used to be echoed straight into this message unescaped -
		// fatal() just die()s the string as raw HTML, so a crafted `?type=<script>...` link was a
		// reflected XSS. It's only ever used for display here, so htmlspecialchars() it.
		fatal("Sorry. I don't know what the type '".htmlspecialchars($_GET['type'])."' means.\n");
}

mysql_close($conn);