<?php
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
require_once('../settings.php');
header('Content-Type: application/json');
// D8 table identical to the JS version in class_team_htmlout.php
$D8_TABLE = array(
    1 => array('av'),
    2 => array('av','pa'),
    3 => array('av','ma','pa'),
    4 => array('av','ma','pa'),
    5 => array('ma','pa'),
    6 => array('ag','ma'),
    7 => array('ag','st'),
    8 => array('ma','st','ag','av','pa')  // Any
);
try {
    $playerId = isset($_POST['player_id']) ? (int)$_POST['player_id'] : 0;
    $sppCost  = isset($_POST['spp_cost'])  ? (int)$_POST['spp_cost']  : 0;
    if (!$playerId || !$sppCost) {
        throw new Exception('Missing required parameters');
    }
    // SECURITY: this endpoint is called directly (not through header.php's normal bootstrap), so
    // it never checked who was asking - anyone, logged in or not, could POST any player_id here
    // and it would create a real "pending_rolls" row for that player with no ownership check at
    // all. The actual grant (in class_team_htmlout.php's apply_random_skill/apply_random_stat)
    // does check team ownership, but that's no reason to leave this earlier step wide open -
    // check login + team ownership (or global admin) here too, same rule as everywhere else.
    session_start();
    if (empty($_SESSION['logged_in']) || empty($_SESSION['coach_id'])) {
        http_response_code(403);
        echo json_encode(array('error' => 'You must be logged in.'));
        exit;
    }
    // CSRF protection: same site-wide token every other POST endpoint requires (set in
    // $_SESSION by header.php when the team page that calls this endpoint was loaded).
    // This file bypasses header.php, so it has to check it itself.
    $submittedCsrfToken = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (empty($_SESSION['csrf_token']) || !is_string($submittedCsrfToken) || !hash_equals($_SESSION['csrf_token'], $submittedCsrfToken)) {
        http_response_code(403);
        echo json_encode(array('error' => 'Security check failed. Please reload the page and try again.'));
        exit;
    }
    $sessionCoachId = (int) $_SESSION['coach_id'];
    $conn = mysqli_connect($db_host, $db_user, $db_passwd, $db_name);
    if (!$conn) {
        throw new Exception('Database connection failed');
    }
    mysqli_set_charset($conn, 'utf8');
    $ownerRow = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT teams.owned_by_coach_id FROM players JOIN teams ON players.owned_by_team_id = teams.team_id WHERE players.player_id = $playerId"));
    $myRing = mysqli_fetch_assoc(mysqli_query($conn, "SELECT ring FROM coaches WHERE coach_id = $sessionCoachId"));
    $isOwner = ($ownerRow && (int) $ownerRow['owned_by_coach_id'] === $sessionCoachId);
    $isGlobalAdmin = ($myRing && (int) $myRing['ring'] === 5); // T_RING_GLOBAL_ADMIN
    if (!$isOwner && !$isGlobalAdmin) {
        mysqli_close($conn);
        http_response_code(403);
        echo json_encode(array('error' => 'You do not have permission to roll for this player.'));
        exit;
    }
    // Check for existing pending roll — return it if found
    $check = mysqli_query($conn,
        "SELECT roll_id, roll_data FROM pending_rolls "
        . "WHERE player_id = $playerId AND is_confirmed = 0 "
        . "AND roll_type = 'stat' LIMIT 1"
    );
    if ($check && mysqli_num_rows($check) > 0) {
        $row = mysqli_fetch_assoc($check);
        echo json_encode(array(
            'roll_data' => json_decode($row['roll_data'], true),
            'pending'   => true,
            'roll_id'   => $row['roll_id']
        ));
        mysqli_close($conn);
        exit;
    }
    // Perform the D8 roll server-side
    $roll    = mt_rand(1, 8);
    $offered = $D8_TABLE[$roll];
    $isAny   = ($roll === 8);
    $rollData = array(
        'roll'     => $roll,
        'offered'  => $offered,
        'is_any'   => $isAny,
        'spp_cost' => $sppCost
    );
    $rollDataJson = json_encode($rollData);
    // Save to pending_rolls
    $esc = mysqli_real_escape_string($conn, $rollDataJson);
    mysqli_query($conn,
        "INSERT INTO pending_rolls "
        . "(player_id, roll_type, roll_data, is_confirmed) "
        . "VALUES ($playerId, 'stat', '$esc', 0)"
    );
    echo json_encode(array(
        'roll_data' => $rollData,
        'pending'   => false,
        'roll_id'   => (int)mysqli_insert_id($conn)
    ));
    mysqli_close($conn);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(array('error' => $e->getMessage()));
}