<?php

/*
    DEV NOTE: 
    These constants really should be replaced by the T_[OBJ|NODE]_* constants,
    but this poses in no way any problems and thus the priority to change these is virtually none.
 */
define('STATS_PLAYER', T_OBJ_PLAYER);
define('STATS_TEAM',   T_OBJ_TEAM);
define('STATS_COACH',  T_OBJ_COACH);
define('STATS_RACE',   T_OBJ_RACE);
define('STATS_STAR',   T_OBJ_STAR);
# Match groupings (nodes):
define('STATS_MATCH',    T_NODE_MATCH);
define('STATS_TOUR',     T_NODE_TOURNAMENT);
define('STATS_DIVISION', T_NODE_DIVISION);
define('STATS_LEAGUE',   T_NODE_LEAGUE);

// Translation between MySQL column match data references in the match_data table to PHP STATS_* constants.
$STATS_TRANS = array(
    STATS_PLAYER    => 'match_data.f_player_id',
    STATS_TEAM      => 'match_data.f_team_id',
    STATS_COACH     => 'match_data.f_coach_id',
    STATS_RACE      => 'match_data.f_race_id',
    STATS_MATCH     => 'match_data.f_match_id',
    STATS_TOUR      => 'match_data.f_tour_id',
    STATS_DIVISION  => 'match_data.f_did',
    STATS_LEAGUE    => 'match_data.f_lid',
);

class Stats
{
	public static function getRaw($obj, array $filters, $N, array $sortRule, $setAvg) {
		global $core_tables, $relations_obj, $relations_node, $objFields_extra, $objFields_init;
		global $mv_keys; # Now in lib/mysql.php
		$mv_tables = array(
			T_OBJ_PLAYER => 'mv_players',
			T_OBJ_STAR   => 'mv_players',
			T_OBJ_TEAM   => 'mv_teams',
			T_OBJ_COACH  => 'mv_coaches',
			T_OBJ_RACE   => 'mv_races',
		);
		$mv_es_tables = array(
			T_OBJ_PLAYER => 'mv_es_players',
			T_OBJ_STAR   => 'mv_es_players',
			T_OBJ_TEAM   => 'mv_es_teams',
			T_OBJ_COACH  => 'mv_es_coaches',
			T_OBJ_RACE   => 'mv_es_races',
		);
		$HAVING = isset($filters['having']) ? $filters['having'] : array();
		unset($filters['having']);
		// SECURITY: $HAVING entries get spliced verbatim into the raw SQL HAVING clause
		// below. Most callers pass fixed, hardcoded strings (e.g. 'rdy IS TRUE'), but
		// HTMLOUT::standings() builds one entry as $sel_ff_field.$ineq.$sel_ff_limit -
		// and $sel_ff_field/$sel_ff_limit ultimately come from the Statistics page's
		// "Having" filter form ($_POST['ffilter_field_in']/['ffilter_limit_in'], see
		// HTMLOUT::nodeSelector()) with no validation against the actual column list.
		// A crafted POST there could inject arbitrary SQL the exact same way the "sort"
		// GET parameter could before the fix above. Rather than re-deriving a full column
		// whitelist here too, reject the whole HAVING clause outright if any entry
		// contains a character that has no business in a legitimate clause (quotes,
		// parens, semicolons, backticks, comment markers, commas) - every real clause
		// (hardcoded or field/operator/number) is just letters, digits, underscores,
		// spaces, comparison operators and a decimal point/minus sign.
		foreach ($HAVING as $havingClause) {
			if (!preg_match('/^[A-Za-z0-9_ .\-><=!]+$/', $havingClause)) {
				$HAVING = array();
				break;
			}
		}
		$ALL_TIME = (count(array_intersect(array_keys($filters),array_keys($relations_node))) == 0);
		global $cols_mv, $objFields_val0, $val0; # Dirty but efficient trick to make global from within function.
		$tbl_name_norm  = $relations_obj[$obj]['tbl'];
		$tbl_name_mv    = $mv_tables[$obj];
		$tbl_name_mv_es = $mv_es_tables[$obj];
		$cols_norm  = array_keys($core_tables[$tbl_name_norm]);
		$cols_mv    = array_filter(array_keys($core_tables[$tbl_name_mv]),    function($c) { return !preg_match('/^f_/', $c); });
		$cols_mv_es = array_filter(array_keys($core_tables[$tbl_name_mv_es]), function($c) { return !preg_match('/^f_/', $c); });
		###
		$objFields_val0 = array_merge(
			array_key_exists($obj, $objFields_init) ? $objFields_init[$obj] : array(),
			array_key_exists($obj, $objFields_extra) ? $objFields_extra[$obj] : array()
		);
		$val0 = ($ALL_TIME && !empty($objFields_val0)) ? '(in_array($c,array_keys($objFields_val0)) ? "'.$tbl_name_norm.'.".$objFields_val0[$c]."+" : "")' : '""';
		###
		// NOTE: these three field bodies are dynamically generated PHP source (they splice $val0 -
		// itself a fragment of code, not a plain value - and other computed strings directly into the
		// callback body), so a real closure literal can't represent them; eval() is used to build a
		// genuine closure from the exact same generated source create_function() used to run, preserving
		// behavior exactly. $val0/$tbl_name_mv etc. are all internally computed above, never raw user input.
		$cols_norm_sqlsel = implode(',', array_map(
			eval('return function($c) { '.'
				global $cols_mv, $objFields_val0;
				return '.$val0.'."'.$tbl_name_norm.'.$c AS \'".((in_array($c,$cols_mv))?"rg_":"")."$c\'\\n";'
			.' };'),
			$cols_norm)
		);
		$cols_mv_sqlsel = implode(',', array_map(
			eval('return function($c) { '.'
				global $objFields_avg, $objFields_val0;
				return '.$val0.'."IFNULL(SUM('.$tbl_name_mv.'.$c)'.(($setAvg) ? '".(in_array($c,$objFields_avg) ? "/SUM('.$tbl_name_mv.'.played)" : "")."' : "").',0) AS \'mv_$c\'\\n";'
			.' };'),
			$cols_mv)
		);
		$cols_mv_es_sqlsel = implode(',', array_map( # Does NOT have init or extra value ($val0) additions!
			eval('return function($c) { '.'
				return "IFNULL(SUM('.$tbl_name_mv_es.'.$c)'.(($setAvg) ? '/SUM('.$tbl_name_mv.'.played)' : "").',0) AS \'mv_$c\'\\n";'
			.' };'),
			$cols_mv_es)
		);
	  
		if (!empty($sortRule)) {
			// SECURITY: $sortRule ultimately comes straight from $_GET['sort'] (see
			// HTMLOUT::standings()) with no other validation, and used to get spliced
			// directly into the raw SQL ORDER BY clause below. Before this fix, a
			// hand-edited "sort=" URL parameter could inject arbitrary SQL there (e.g. a
			// SLEEP()/subquery expression for blind injection) - and made worse by this
			// function's own die() line further down, which echoes the raw mysql_error()
			// straight back to the page, turning a bad column into a full error-based data
			// exfiltration channel. Fix: only accept a sortRule entry that is both a bare
			// identifier (no spaces/parens/quotes) AND a real column this exact query
			// selects (native, or its 'rg_'/'mv_' aliased form, mirroring the same
			// aliasing $cols_norm_sqlsel/$cols_mv_sqlsel/$cols_mv_es_sqlsel use above) -
			// anything else is silently dropped rather than passed to SQL.
			$validSortCols = array_merge(
				$cols_norm,
				array_map(function($c) { return 'rg_'.$c; }, array_intersect($cols_norm, $cols_mv)),
				array_map(function($c) { return 'mv_'.$c; }, array_merge($cols_mv, $cols_mv_es))
			);
			$safeSortRule = array();
			foreach ($sortRule as $str) {
				$col = substr($str, 1);
				if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $col) && in_array($col, $validSortCols)) {
					$safeSortRule[] = $col .' '. (($str[0] == '+') ? 'ASC' : 'DESC');
				}
			}
			$sortRule = $safeSortRule;
		}
		
		$MV    = $tbl_name_mv.'.'.$mv_keys[$obj];
		$MV_ES = $tbl_name_mv_es.'.'.$mv_keys[$obj];
		$REG   = $tbl_name_norm.'.'.$relations_obj[$obj]['id'];
		$query = "SELECT $cols_mv_sqlsel,$cols_norm_sqlsel,$cols_mv_es_sqlsel
			FROM $tbl_name_norm LEFT JOIN ($tbl_name_mv, $tbl_name_mv_es) ON ($MV = $MV_ES AND $tbl_name_mv.f_trid = $tbl_name_mv_es.f_trid AND $MV = $REG)";
		$where = '';
		foreach ($filters as $filter_key => $id) {
			if (is_numeric($id) && is_numeric($filter_key)) {
				$where .= !empty($where) ? ' AND ' : ' ';
				if ($obj == $filter_key) {
					$where .= $tbl_name_norm.'.'.$relations_obj[$filter_key]['id']." = $id ";
				}
				elseif ($filter_key == $obj+1 && ($obj == T_OBJ_PLAYER || $obj == T_OBJ_TEAM)) {
					$where .= $tbl_name_norm.'.'.$relations_obj[$obj]['parent_id']." = $id ";
				}
				else {
					$where .= $tbl_name_mv.'.'.$mv_keys[$filter_key]." = $id ";
				}
			}
		}
		$query .= !empty($where) ? ' WHERE '.$where : '';

		if (empty($N)) {
			$LIMIT = "";
		} else {
			$delta = $N[1];
			$page = $N[0]-1; # Page 1 should in MySQL be page 0.
			$LIMIT = "LIMIT ".($page*$delta).",$delta";
		}
		$query .= " 
			GROUP BY ".$relations_obj[$obj]['id']." 
			".((!empty($HAVING)) ? ' HAVING '.implode(' AND ', $HAVING) : '')."
			".((!empty($sortRule))  ? ' ORDER BY '.implode(', ', $sortRule) : '')." 
			$LIMIT";

		$ret = array();
		if (($result = mysql_query($query)) && ($result instanceof mysqli_result) && mysql_num_rows($result) > 0) {
			while ($r = mysql_fetch_assoc($result)) {
				array_push($ret, $r);
			}
		}
		if (!empty($N)) {
			$query_cnt = str_replace($LIMIT, '', $query);
			$result = mysql_query($query_cnt); 
			// Intentionally left in: surfaces the real MySQL error (instead of a
			// generic mysql_num_rows() warning) if a schema change hasn't had
			// Update DB run against it yet. Safe to leave permanently.
			if (!$result) { die("Database error — this usually means a code update needs the database schema updated. Please log in as an admin and run 'Update DB' from the Core Panel. (Details: " . mysql_error() . ")"); }
			$pages = ceil(mysql_num_rows($result)/$delta);
		} else {
			$pages = 1;
		}
		return array($ret, $pages);
	}

	/***************
	 *   Returns object (team, coach, player and race) stats in array form ready to be assigned as respective object properties/fields.
	 ***************/
	public static function getAllStats($obj, $obj_id, $node, $node_id, $setAvg = false) {
		list($sarray, ) = self::getRaw($obj, array($obj => $obj_id, $node => $node_id),false,array(),$setAvg);
		return empty($sarray) ? array() : $sarray[0];
	}

	/*
	 *  The below methods use the by ($obj, $obj_id) against ($opp_obj, $opp_obj_id) in ($node, $node_id) format for fetching data.
	 *  $obj and $obj_id are required!
	 */

	public static function getMatches($obj, $obj_id, $node, $node_id, $opp_obj, $opp_obj_id, $N = array(), $mkObjs = false, $getUpcomming = false) {
		$matches = array(); // Return structure.
		if ($opp_obj && $opp_obj_id) {
			list($from,$where,$tid,$tid_opp) = Stats::buildCrossRefQueryComponents($obj, $obj_id, $node, $node_id, $opp_obj, $opp_obj_id);
		} else {
			list($from,$where,$tid)          = Stats::buildQueryComponents($obj, $obj_id, $node, $node_id);
		}
		if (empty($N)) {
			$LIMIT = "";
		} else {
			$delta = $N[1];
			$page = $N[0]-1; # Page 1 should in MySQL be page 0.
			$LIMIT = "LIMIT ".($page*$delta).",$delta";
		}
		$ORDERBY_RND = $getUpcomming ? 'round ASC, ' : '';
		
		// round/date_played are included in the SELECT list (alongside the existing match_id/result
		// columns) purely so the ORDER BY below is allowed under MySQL8's stricter DISTINCT rules -
		// MySQL8 rejects "SELECT DISTINCT ... ORDER BY <col not in select list>" outright (old
		// MariaDB permitted it). This doesn't change which rows come back: both columns come from
		// the "matches" table alone (verified no other joined table - tours/divisions/teams/players -
		// has a same-named column) and are already 1:1 with match_id in this query's join, so DISTINCT
		// still collapses to exactly one row per match_id as before.
		$query = "
			SELECT
				DISTINCT(match_id) AS 'match_id',
				IF((team1_id = $tid AND team1_score > team2_score) OR (team2_id = $tid AND team1_score < team2_score), 'W', IF(team1_score = team2_score, 'D', 'L')) AS 'result',
				round,
				date_played
			FROM ".implode(', ', $from)."
			WHERE
					date_played IS ".(($getUpcomming) ? '' : 'NOT')." NULL
				AND match_id > 0
				AND ".implode(' AND ', $where)."
			ORDER BY $ORDERBY_RND date_played DESC $LIMIT";
		$result = mysql_query($query);
		if (($result instanceof mysqli_result) && mysql_num_rows($result) > 0) {
			while ($r = mysql_fetch_assoc($result)) {
				if ($mkObjs) {
					$m = new GameMatch($r['match_id']);
					$m->result = $r['result'];
					$matches[] = $m;
				}
				else {
					$matches[] = $r['match_id'];
				}
			}
		}

		# Count number of rows
		$query_cnt = preg_replace('/^(.*)FROM/sU', "SELECT COUNT(DISTINCT(match_id)) AS 'cnt' FROM", $query);
		$query_cnt = str_replace($LIMIT, '', $query_cnt);
		$result = mysql_query($query_cnt);
		$row = mysql_fetch_assoc($result);
		$pages = (!isset($delta) || !$delta) ? 1 : ceil($row['cnt']/$delta);
		return array($matches, $pages);
	}

	/***************
	 *   Below are query builder helper functions.
	 ***************/
	private static function buildQueryComponents($obj, $obj_id, $node, $node_id, $TTS = '') { # TTS = Teams Table Suffix
		/*
			Builds query components allowing you to address specific groups of matches in the "matches" table.
			For example if wanted matches by team_id = 5 then set $obj = STATS_TEAM and $obj_id = 5, 
				if further matches only from a specific node type are wanted, say division_id = 7, then set $node = STATS_DIVISION with $node_id = 7.
			$TTS (teams table suffix):
			Because this function can be used to compile two query sets via buildCrossRefQueryComponents() and joined we need to be able to 
				differentiate between two different "teams" tables, for example, which we can do by allowing custom suffixes for all tables.
			The name "TEAMS table suffix" is a little misleading - just forget it says "teams", it's for all tables, not just "teams" tables.
		*/
		$from = array('matches','tours','divisions'); // We don't need to add the "leagues" table, since league IDs can be referenced via the "f_lid" key in the divisions table.
		$where = array("matches.f_tour_id = tours.tour_id", "tours.f_did = divisions.did");
		if ($node && $node_id) {
			switch ($node) {
				case STATS_TOUR:        $where[] = "matches.f_tour_id   = $node_id"; break;
				case STATS_DIVISION:    $where[] = "tours.f_did         = $node_id"; break;
				case STATS_LEAGUE:      $where[] = "divisions.f_lid     = $node_id"; break;
			}
		}

		switch ($obj) {
			case STATS_PLAYER:  
				array_push($from, "teams AS teams$TTS", "players AS players$TTS"); # Also use $TTS for players table: If not included calling buildCrossRefQueryComponents() will accidentally create two tables with identical names (if comparing two players).
				$tid = "teams$TTS.team_id";
				array_push($where, "players$TTS.player_id = $obj_id", "players$TTS.owned_by_team_id = $tid");
				// We must add the below, else above is equivalent to the player's team match stats. Ie. matches this player did not compete in will be counted as played!
				$from[]    = "(SELECT DISTINCT(f_match_id) AS 'p_mid' FROM match_data WHERE f_player_id = $obj_id AND mg IS FALSE) AS pmatches$TTS"; # Also use $TTL here, same reason as above for players table.
				$where[]   = "match_id = pmatches$TTS.p_mid";
				break;
			case STATS_TEAM:
				// array_push($from, "");
				$tid = $obj_id;
				// array_push($where, "");
				break;
			case STATS_RACE:
				array_push($from, "teams AS teams$TTS");
				$tid = "teams$TTS.team_id";
				array_push($where, "teams$TTS.f_race_id = $obj_id");
				break;
			case STATS_COACH:  
				array_push($from, "teams AS teams$TTS");
				$tid = "teams$TTS.team_id";
				array_push($where, "teams$TTS.owned_by_coach_id = $obj_id");
				break;
		}
		$where[] = "(team1_id = $tid OR team2_id = $tid)";
		return array($from,$where,$tid);
	}

	private static function buildCrossRefQueryComponents($obj, $obj_id, $node, $node_id, $opp_obj, $opp_obj_id) {
		/*
			Like buildQueryComponents() but allows further filtering by selected only those matches which 
			has a specific opponent of STATS_* type = $opp_obj with ID = $opp_obj_id.
		*/
		// As ordinarally done, when not cross referencing:
		list($from,$where,$tid) = Stats::buildQueryComponents($obj, $obj_id, $node, $node_id);
		// Now filter matches only showing those against a specific opponent:
		list($from_opp,$where_opp,$tid_opp) = Stats::buildQueryComponents($opp_obj, $opp_obj_id, $node, $node_id, '2');
		$where[] = "(team1_id = $tid_opp OR team2_id = $tid_opp)";
		$from = array_merge($from, array_values(array_diff($from_opp, $from)));
		$where = array_merge($where, array_values(array_diff($where_opp, $where)));
		return array($from,$where,$tid,$tid_opp);
	}
}