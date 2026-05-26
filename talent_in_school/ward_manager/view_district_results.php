<?php
session_start();

// 🔐 SESSION TIMEOUT: 1 minute (60 seconds)
$session_timeout = 60; // seconds

// Check if session has expired due to inactivity
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $session_timeout)) {
    // Session expired - destroy and redirect to login
    session_unset();
    session_destroy();
    header("Location: /talent_in_school/login/unified_login.php?role=ward_manager&error=session_expired");
    exit;
}

// Update last activity timestamp
$_SESSION['last_activity'] = time();

include "../component/connect.php";

// ✅ Only Ward Manager can access
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'ward_manager') {
    header("Location: ../login/unified_login.php?role=ward_manager");
    exit;
}

// 🔧 Fetch session data (matches unified_login.php keys)
$wm_region   = $_SESSION['region'] ?? '';
$wm_district = $_SESSION['district'] ?? '';
$wm_ward     = $_SESSION['ward'] ?? '';
$wm_name     = $_SESSION['user_name'] ?? 'Ward Manager';

define('PASS_THRESHOLD', 50);

// 🔧 Helper: Calculate grade point if column doesn't exist
function calculateGradePoint($grade) {
    $first = strtoupper($grade[0] ?? '');
    return match($first) {
        'A' => 4.0,
        'B' => 3.0,
        'C' => 2.0,
        'D' => 1.0,
        default => 0.0
    };
}

// 🔧 Helper: Generate remarks if column doesn't exist
function generateRemarks($score) {
    return $score >= 75 ? 'Excellent' : 
           ($score >= 50 ? 'Pass' : 'Needs Improvement');
}

/* ===============================
   🎯 FETCH FILTER VALUES
   =============================== */
$selected_comp = isset($_GET['filter_comp']) ? (int)$_GET['filter_comp'] : 0;
$selected_year = isset($_GET['filter_year']) ? (int)$_GET['filter_year'] : 0;

// Validate competition filter (1-4 or 0)
if ($selected_comp < 0 || $selected_comp > 4) { $selected_comp = 0; }

/* ===============================
   🔄 AJAX LIVE SEARCH HANDLER (Must be at TOP before any output)
   =============================== */
if (isset($_GET['ajax_search']) && $_GET['ajax_search'] === '1') {
    header('Content-Type: application/json');
    
    $search_term = trim($_GET['q'] ?? '');
    $school_filter = trim($_GET['school_filter'] ?? '');
    $talent_filter = trim($_GET['talent_filter'] ?? '');
    $status_filter = trim($_GET['status_filter'] ?? '');
    $ajax_comp = isset($_GET['filter_comp']) ? (int)$_GET['filter_comp'] : 0;
    $ajax_year = isset($_GET['filter_year']) ? (int)$_GET['filter_year'] : 0;
    
    // ✅ Base query with WARD scope - using CORRECT table: `results`
    $query = "SELECT r.*, s.student_name, s.username, s.talent, s.club, sch.school_name, sch.school_id 
              FROM results r 
              JOIN students s ON r.student_id = s.id 
              JOIN schools sch ON s.school_id = sch.school_id 
              WHERE sch.region = ? AND sch.district = ? AND sch.ward = ?";
    $params = [$wm_region, $wm_district, $wm_ward];
    
    // Apply filters
    if (!empty($school_filter)) { 
        $query .= " AND sch.school_id = ?"; 
        $params[] = $school_filter; 
    }
    if (!empty($talent_filter)) { 
        $query .= " AND r.talent_name = ?"; 
        $params[] = $talent_filter; 
    }
    if (!empty($status_filter) && in_array($status_filter, ['Pending', 'Promoted', 'Not Pending'])) { 
        $query .= " AND r.status = ?"; 
        $params[] = $status_filter; 
    }
    // 🎯 Apply competition filter
    if ($ajax_comp > 0) {
        $query .= " AND r.competition_number = ?";
        $params[] = $ajax_comp;
    }
    // 🎯 Apply year filter
    if ($ajax_year > 0) {
        $query .= " AND r.competition_year = ?";
        $params[] = $ajax_year;
    }
    
    // Apply search term
    if (!empty($search_term)) {
        $sp = "%$search_term%";
        $query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR r.talent_name LIKE ? OR sch.school_name LIKE ?)";
        $params = array_merge($params, [$sp, $sp, $sp, $sp]);
    }
    
    // 🎯 SORT: By competition number first, then by date, school, student
    $query .= " ORDER BY r.competition_number ASC, r.uploaded_at DESC, sch.school_name ASC, s.student_name ASC LIMIT 200";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format output for AJAX - Group by competition number
    $grouped_output = [];
    foreach ($results as $r) {
        $gradeClass = match(strtolower($r['grade'][0] ?? '')) {
            'a' => 'grade-a', 'b' => 'grade-b', 'c' => 'grade-c', 'd' => 'grade-d', default => 'grade-f'
        };
        $statusClass = match($r['status']) {
            'Pending' => 'status-pending',
            'Promoted' => 'status-promoted',
            default => 'status-not-pending'
        };
        
        $total_score = (int)($r['total_score'] ?? 0);
        $isAwarded = ($total_score >= PASS_THRESHOLD);
        $awardText = $isAwarded ? '🏆 Awarded' : '🎖️ Not Awarded';
        $awardClass = $isAwarded ? 'award-yes' : 'award-no';
        
        // Handle optional columns gracefully
        $grade_point = isset($r['grade_point']) ? $r['grade_point'] : calculateGradePoint($r['grade'] ?? 'F');
        $remarks = $r['remarks'] ?? generateRemarks($total_score);
        
        $comp_num = $r['competition_number'] ?? 1;
        if (!isset($grouped_output[$comp_num])) { $grouped_output[$comp_num] = []; }
        
        $grouped_output[$comp_num][] = [
            'school_name' => htmlspecialchars($r['school_name'] ?? 'Unknown'),
            'student_name' => htmlspecialchars($r['student_name'] ?? '—'),
            'username' => htmlspecialchars($r['username'] ?? '—'),
            'talent' => htmlspecialchars($r['talent'] ?? '—'),
            'total_score' => $total_score,
            'grade' => htmlspecialchars($r['grade'] ?? '—'),
            'grade_class' => $gradeClass,
            'grade_point' => number_format($grade_point, 1),
            'remarks' => htmlspecialchars($remarks),
            'status' => htmlspecialchars($r['status'] ?? 'Unknown'),
            'status_class' => $statusClass,
            'award_text' => $awardText,
            'award_class' => $awardClass,
            'uploaded_at' => !empty($r['uploaded_at']) ? date('M d, Y h:i A', strtotime($r['uploaded_at'])) : '—',
            'competition_number' => $comp_num,
            'competition_year' => $r['competition_year'] ?? date('Y')
        ];
    }
    
    // Sort competitions numerically
    ksort($grouped_output);
    
    echo json_encode(['success' => true, 'data' => $grouped_output, 'count' => count($results)]);
    exit;
}

/* ===============================
   📋 FETCH DATA FOR INITIAL PAGE LOAD
   =============================== */
$all_results = [];
$scope_warning = '';

if (empty($wm_region) || empty($wm_district) || empty($wm_ward)) {
    $scope_warning = "⚠️ Warning: Manager region/district/ward not set in session. No results will display.";
    error_log("WARNING: Empty scope in session for ward_manager ID: " . ($_SESSION['user_id'] ?? 'unknown'));
}

// ✅ Count unique schools in ward - using CORRECT table: `results`
$schools_count_stmt = $pdo->prepare("
    SELECT COUNT(DISTINCT sch.school_id) 
    FROM results r 
    JOIN students s ON r.student_id = s.id 
    JOIN schools sch ON s.school_id = sch.school_id 
    WHERE sch.region = ? AND sch.district = ? AND sch.ward = ?
");
$schools_count_stmt->execute([$wm_region, $wm_district, $wm_ward]);
$schools_count = (int)$schools_count_stmt->fetchColumn();

// Fetch unique schools in ward for filter dropdown
$schools_stmt = $pdo->prepare("
    SELECT DISTINCT sch.school_id, sch.school_name 
    FROM results r 
    JOIN students s ON r.student_id = s.id 
    JOIN schools sch ON s.school_id = sch.school_id 
    WHERE sch.region = ? AND sch.district = ? AND sch.ward = ? 
    ORDER BY sch.school_name ASC
");
$schools_stmt->execute([$wm_region, $wm_district, $wm_ward]);
$available_schools = $schools_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch unique talents in ward
$talents_stmt = $pdo->prepare("
    SELECT DISTINCT r.talent_name 
    FROM results r 
    JOIN students s ON r.student_id = s.id 
    JOIN schools sch ON s.school_id = sch.school_id 
    WHERE sch.region = ? AND sch.district = ? AND sch.ward = ? 
    AND r.talent_name IS NOT NULL AND r.talent_name != ''
    ORDER BY r.talent_name ASC
");
$talents_stmt->execute([$wm_region, $wm_district, $wm_ward]);
$available_talents = $talents_stmt->fetchAll(PDO::FETCH_COLUMN);

// 🎯 Fetch available competition numbers for this ward
$comps_stmt = $pdo->prepare("
    SELECT DISTINCT r.competition_number 
    FROM results r 
    JOIN students s ON r.student_id = s.id 
    JOIN schools sch ON s.school_id = sch.school_id 
    WHERE sch.region = ? AND sch.district = ? AND sch.ward = ? 
    ORDER BY r.competition_number ASC
");
$comps_stmt->execute([$wm_region, $wm_district, $wm_ward]);
$available_comps = $comps_stmt->fetchAll(PDO::FETCH_COLUMN);

// 🎯 Fetch available years for this ward
$years_stmt = $pdo->prepare("
    SELECT DISTINCT r.competition_year 
    FROM results r 
    JOIN students s ON r.student_id = s.id 
    JOIN schools sch ON s.school_id = sch.school_id 
    WHERE sch.region = ? AND sch.district = ? AND sch.ward = ? 
    ORDER BY r.competition_year DESC
");
$years_stmt->execute([$wm_region, $wm_district, $wm_ward]);
$available_years = $years_stmt->fetchAll(PDO::FETCH_COLUMN);

// Validate selected year against available years
if ($selected_year != 0 && !in_array($selected_year, $available_years)) { $selected_year = 0; }
// Validate selected comp against available comps
if ($selected_comp != 0 && !in_array($selected_comp, $available_comps)) { $selected_comp = 0; }

$status_options = ['Pending', 'Promoted', 'Not Pending'];

// Build main query for initial page load (only if NOT ajax search)
if (!isset($_GET['ajax_search'])) {
    $s_query = "SELECT r.*, s.student_name, s.username, s.talent, s.club, sch.school_name, sch.school_id 
                FROM results r 
                JOIN students s ON r.student_id = s.id 
                JOIN schools sch ON s.school_id = sch.school_id 
                WHERE sch.region = ? AND sch.district = ? AND sch.ward = ?";
    $s_params = [$wm_region, $wm_district, $wm_ward];
    
    $school_filter = trim($_GET['school_filter'] ?? '');
    $talent_filter = trim($_GET['talent_filter'] ?? '');
    $status_filter = trim($_GET['status_filter'] ?? '');
    $search_r = trim($_GET['results_search'] ?? '');
    
    if (!empty($school_filter)) { 
        $s_query .= " AND sch.school_id = ?"; 
        $s_params[] = $school_filter; 
    }
    if (!empty($talent_filter)) { 
        $s_query .= " AND r.talent_name = ?"; 
        $s_params[] = $talent_filter; 
    }
    if (!empty($status_filter) && in_array($status_filter, $status_options)) { 
        $s_query .= " AND r.status = ?"; 
        $s_params[] = $status_filter; 
    }
    // 🎯 Apply competition filter
    if ($selected_comp > 0) {
        $s_query .= " AND r.competition_number = ?";
        $s_params[] = $selected_comp;
    }
    // 🎯 Apply year filter
    if ($selected_year > 0) {
        $s_query .= " AND r.competition_year = ?";
        $s_params[] = $selected_year;
    }
    if (!empty($search_r)) { 
        $sp = "%$search_r%"; 
        $s_query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR r.talent_name LIKE ? OR sch.school_name LIKE ?)"; 
        $s_params = array_merge($s_params, [$sp,$sp,$sp,$sp]); 
    }
    
    // 🎯 SORT: By competition number first, then by date, school, student
    $s_query .= " ORDER BY r.competition_number ASC, r.uploaded_at DESC, sch.school_name ASC, s.student_name ASC";
    
    $stmt = $pdo->prepare($s_query);
    $stmt->execute($s_params);
    $all_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // 🎯 Group results by competition number for display
    $grouped_results = [];
    foreach ($all_results as $result) {
        $comp_num = $result['competition_number'] ?? 1;
        if (!isset($grouped_results[$comp_num])) {
            $grouped_results[$comp_num] = [];
        }
        $grouped_results[$comp_num][] = $result;
    }
    ksort($grouped_results);
}

// Calculate stats with safe defaults
$total_results = count($all_results);
$pending_count = count(array_filter($all_results, fn($r) => ($r['status'] ?? '') === 'Pending'));
$passed_count = count(array_filter($all_results, fn($r) => ((int)($r['total_score'] ?? 0)) >= PASS_THRESHOLD && ($r['status'] ?? '') !== 'Pending'));

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>View Ward Results - <?= htmlspecialchars($wm_ward) ?></title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
           /* ===== CSS VARIABLES & THEME ===== */
:root {
    --primary: #3b82f6;
    --primary-dark: #2563eb;
    --primary-light: #dbeafe;
    --success: #10b981;
    --success-light: #d1fae5;
    --warning: #f59e0b;
    --warning-light: #fef3c7;
    --danger: #ef4444;
    --danger-light: #fee2e2;
    --info: #8b5cf6;
    
    --bg-page: #f8fafc;
    --bg-card: #ffffff;
    --bg-hover: #f1f5f9;
    --bg-active: #e2e8f0;
    
    --text-primary: #1e293b;
    --text-secondary: #475569;
    --text-light: #64748b;
    --text-muted: #94a3b8;
    
    --border: #e2e8f0;
    --border-focus: #3b82f6;
    --shadow-sm: 0 1px 2px rgba(0,0,0,0.05);
    --shadow-md: 0 3px 8px rgba(0,0,0,0.08);
    --shadow-lg: 0 10px 25px rgba(0,0,0,0.12);
    
    --radius-sm: 8px;
    --radius-md: 12px;
    --radius-lg: 16px;
    
    --transition: all 0.2s ease;
    --font-base: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
    --font-mono: 'SF Mono', Monaco, 'Cascadia Code', monospace;
}

/* ===== RESET & BASE ===== */
* { box-sizing: border-box; margin: 0; padding: 0; }

html { scroll-behavior: smooth; }

body {
    font-family: var(--font-base);
    background: var(--bg-page);
    color: var(--text-primary);
    line-height: 1.5;
    font-size: 0.95rem;
    -webkit-font-smoothing: antialiased;
    -moz-osx-font-smoothing: grayscale;
}

/* ===== CONTAINER ===== */
.container {
    max-width: 1600px;
    margin: 0 auto;
    padding: 20px 16px;
}

/* ===== PAGE HEADER ===== */
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 16px 0 24px;
    border-bottom: 2px solid var(--border);
    margin-bottom: 24px;
    flex-wrap: wrap;
    gap: 12px;
}

.page-header h2 {
    font-size: 1.4rem;
    font-weight: 700;
    color: var(--text-primary);
    display: flex;
    align-items: center;
    gap: 10px;
}

.page-header h2 i { color: var(--primary); }

.ward-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    background: var(--bg-hover);
    color: var(--text-secondary);
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 500;
}

.ward-badge i { color: var(--text-light); }

.btn-back {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 18px;
    background: var(--bg-card);
    color: var(--text-primary);
    text-decoration: none;
    border-radius: var(--radius-sm);
    font-size: 0.9rem;
    font-weight: 500;
    border: 1px solid var(--border);
    transition: var(--transition);
    box-shadow: var(--shadow-sm);
}

.btn-back:hover {
    background: var(--bg-hover);
    border-color: var(--primary);
    transform: translateY(-1px);
    box-shadow: var(--shadow-md);
}

/* ===== DEBUG WARNING ===== */
.debug-warning {
    background: var(--warning-light);
    color: #92400e;
    padding: 12px 16px;
    border-radius: var(--radius-sm);
    border-left: 4px solid var(--warning);
    margin-bottom: 20px;
    font-size: 0.9rem;
}

/* ===== STATS ROW ===== */
.stats-row {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}

.stat-card {
    background: var(--bg-card);
    padding: 18px 20px;
    border-radius: var(--radius-md);
    text-align: center;
    box-shadow: var(--shadow-md);
    border: 1px solid var(--border);
    transition: var(--transition);
}

.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-lg);
}

.stat-card.stat-pending { border-top: 4px solid var(--warning); }
.stat-card.stat-passed { border-top: 4px solid var(--success); }

.stat-value {
    font-size: 1.6rem;
    font-weight: 700;
    color: var(--text-primary);
    margin-bottom: 4px;
    line-height: 1.2;
}

.stat-label {
    font-size: 0.8rem;
    color: var(--text-light);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-weight: 500;
}

/* ===== FILTERS BAR ===== */
.filters-bar {
    background: var(--bg-card);
    border-radius: var(--radius-md);
    padding: 16px 20px;
    margin-bottom: 24px;
    box-shadow: var(--shadow-md);
    border: 1px solid var(--border);
}

.filters-row {
    display: flex;
    gap: 12px;
    align-items: center;
    flex-wrap: wrap;
}

/* ===== SEARCH BOX ===== */
.search-box {
    position: relative;
    flex: 1;
    min-width: 240px;
    max-width: 400px;
}

.search-box i.fa-magnifying-glass {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--text-muted);
    pointer-events: none;
    font-size: 0.9rem;
}

.search-box input {
    width: 100%;
    padding: 11px 40px 11px 42px;
    border: 2px solid var(--border);
    border-radius: var(--radius-sm);
    font-size: 0.95rem;
    background: var(--bg-card);
    color: var(--text-primary);
    transition: var(--transition);
}

.search-box input:focus {
    outline: none;
    border-color: var(--border-focus);
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}

.search-box input::placeholder { color: var(--text-muted); }

.search-box .loading {
    position: absolute;
    right: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--primary);
    display: none;
    font-size: 0.9rem;
}

.search-box .loading.active { display: block; }

/* ===== FILTER SELECTS ===== */
.filter-select {
    padding: 10px 32px 10px 14px;
    border: 2px solid var(--border);
    border-radius: var(--radius-sm);
    font-size: 0.9rem;
    background: var(--bg-card);
    color: var(--text-primary);
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 12px center;
    background-size: 16px;
    cursor: pointer;
    transition: var(--transition);
    min-width: 130px;
    font-weight: 500;
}

.filter-select:focus {
    outline: none;
    border-color: var(--border-focus);
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}

.filter-select:hover { border-color: var(--text-light); }

.btn-clear {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 10px 14px;
    background: var(--bg-hover);
    color: var(--text-light);
    text-decoration: none;
    border-radius: var(--radius-sm);
    font-size: 0.85rem;
    font-weight: 500;
    transition: var(--transition);
    border: 1px solid transparent;
}

.btn-clear:hover {
    background: var(--bg-active);
    color: var(--danger);
    border-color: var(--danger);
}

/* ===== COMPETITION SECTION ===== */
.competition-section {
    margin-bottom: 28px;
    background: transparent;
}

.competition-header {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 1.15rem;
    font-weight: 700;
    color: var(--text-primary);
    margin-bottom: 14px;
    padding-bottom: 10px;
    border-bottom: 2px solid var(--border);
}

.competition-header i { color: var(--warning); font-size: 1.1rem; }

.badge {
    display: inline-flex;
    align-items: center;
    padding: 4px 12px;
    background: var(--primary);
    color: white;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
}

/* ===== TABLE CONTAINER ===== */
.table-container {
    background: var(--bg-card);
    border-radius: var(--radius-md);
    box-shadow: var(--shadow-md);
    border: 1px solid var(--border);
    overflow: hidden;
}

.table-wrapper {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.table-wrapper::after {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    bottom: 0;
    width: 30px;
    background: linear-gradient(to right, rgba(255,255,255,0), rgba(248,250,252,0.98));
    pointer-events: none;
    border-radius: 0 var(--radius-md) var(--radius-md) 0;
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.9rem;
    min-width: 1100px;
}

thead {
    background: var(--bg-hover);
    border-bottom: 2px solid var(--border);
    position: sticky;
    top: 0;
    z-index: 10;
}

th {
    padding: 14px 16px;
    text-align: left;
    font-weight: 600;
    color: var(--text-secondary);
    white-space: nowrap;
    font-size: 0.78rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

td {
    padding: 14px 16px;
    border-bottom: 1px solid var(--border);
    color: var(--text-secondary);
    vertical-align: middle;
}

tbody tr {
    transition: var(--transition);
    background: var(--bg-card);
}

tbody tr:hover {
    background: var(--bg-hover);
}

tbody tr:nth-child(even) { background: #fcfdfe; }
tbody tr:nth-child(even):hover { background: var(--bg-hover); }

/* ===== CELL STYLES ===== */
.school-cell { font-weight: 500; color: var(--text-primary); min-width: 140px; }
.student-name { font-weight: 600; color: var(--text-primary); }
.username-cell { font-family: var(--font-mono); color: var(--primary-dark); font-size: 0.88rem; }
.talent-cell { color: var(--text-secondary); }
.upload-info { color: var(--text-light); font-size: 0.85rem; white-space: nowrap; }

/* ===== BADGES ===== */
.grade-badge, .status-badge, .award-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 500;
    white-space: nowrap;
}

/* Grade Colors */
.grade-a { background: var(--success-light); color: #065f46; }
.grade-b { background: var(--primary-light); color: #1e40af; }
.grade-c { background: var(--warning-light); color: #92400e; }
.grade-d { background: var(--danger-light); color: #991b1b; }
.grade-f { background: var(--bg-hover); color: var(--text-light); font-weight: 600; }

.grade-point {
    font-size: 0.7rem;
    opacity: 0.85;
    margin-left: 2px;
    font-weight: 400;
}

/* Status Colors */
.status-pending { background: var(--warning-light); color: #92400e; }
.status-promoted { background: var(--success-light); color: #065f46; }
.status-not-pending { background: var(--bg-hover); color: var(--text-light); }

/* Award Colors */
.award-yes { background: var(--warning-light); color: #92400e; }
.award-no { background: var(--bg-hover); color: var(--text-muted); }

/* ===== EMPTY STATE & NO RESULTS ===== */
.empty-state {
    text-align: center;
    padding: 60px 24px;
    color: var(--text-light);
    background: var(--bg-card);
    border-radius: var(--radius-md);
    box-shadow: var(--shadow-md);
    border: 1px solid var(--border);
}

.empty-state i {
    font-size: 3rem;
    color: var(--text-muted);
    margin-bottom: 16px;
    opacity: 0.8;
}

.empty-state strong {
    color: var(--text-primary);
    display: block;
    margin-bottom: 8px;
    font-size: 1.1rem;
}

.empty-state p { margin-top: 8px; font-size: 0.95rem; }

.no-results-msg {
    display: none;
    text-align: center;
    padding: 30px 20px;
    color: var(--text-light);
    background: var(--bg-hover);
    border-radius: 0 0 var(--radius-md) var(--radius-md);
}

.no-results-msg i { font-size: 1.5rem; color: var(--text-muted); margin-bottom: 10px; }
.no-results-msg .search-term { color: var(--primary); font-weight: 600; }

/* ===== RESULTS COUNT ===== */
.results-count {
    text-align: center;
    color: var(--text-light);
    font-size: 0.9rem;
    margin: 8px 0 0;
    font-weight: 500;
}

/* ===== RESPONSIVE DESIGN ===== */
@media (max-width: 1200px) {
    .stats-row { grid-template-columns: repeat(2, 1fr); }
}

@media (max-width: 992px) {
    .container { padding: 16px 12px; }
    
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        padding: 12px 0 20px;
    }
    
    .page-header h2 { font-size: 1.25rem; }
    
    .filters-bar { padding: 14px 16px; }
    
    .filters-row {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
    }
    
    .search-box {
        min-width: 100%;
        max-width: 100%;
    }
    
    .filter-select {
        width: 100%;
        min-width: auto;
    }
    
    .btn-clear {
        align-self: center;
        width: 100%;
        max-width: 200px;
        justify-content: center;
    }
    
    table { font-size: 0.85rem; min-width: 900px; }
    th, td { padding: 12px 12px; }
    
    .grade-badge, .status-badge, .award-badge {
        padding: 4px 10px;
        font-size: 0.75rem;
    }
}

@media (max-width: 576px) {
    .page-header h2 { font-size: 1.15rem; }
    .ward-badge { font-size: 0.8rem; padding: 5px 12px; }
    
    .stats-row { grid-template-columns: 1fr; gap: 12px; }
    .stat-card { padding: 16px 18px; }
    .stat-value { font-size: 1.4rem; }
    
    .competition-header {
        font-size: 1.05rem;
        flex-wrap: wrap;
        gap: 8px;
    }
    
    .badge { font-size: 0.7rem; padding: 3px 10px; }
    
    table { font-size: 0.8rem; min-width: 750px; }
    th, td { padding: 10px 8px; }
    
    .school-cell { min-width: 100px; font-size: 0.85rem; }
    .username-cell { font-size: 0.8rem; }
    .upload-info { font-size: 0.8rem; }
    
    .grade-badge, .status-badge, .award-badge {
        padding: 3px 8px;
        font-size: 0.7rem;
    }
    
    .empty-state { padding: 40px 16px; }
    .empty-state i { font-size: 2.5rem; }
}

/* ===== ACCESSIBILITY ===== */
.filter-select:focus-visible,
.search-box input:focus-visible,
.btn-clear:focus-visible,
.btn-back:focus-visible {
    outline: 2px solid var(--border-focus);
    outline-offset: 2px;
}

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: 0.01ms !important;
        transition-duration: 0.01ms !important;
        scroll-behavior: auto !important;
    }
}

/* ===== UTILITY CLASSES ===== */
.text-center { text-align: center; }
.text-right { text-align: right; }
.font-mono { font-family: var(--font-mono); }
.text-primary { color: var(--primary); }
.text-success { color: var(--success); }
.text-warning { color: var(--warning); }
.text-danger { color: var(--danger); }
.font-bold { font-weight: 700; }
.font-semibold { font-weight: 600; }
.text-sm { font-size: 0.85rem; }
.text-xs { font-size: 0.75rem; }
.mt-1 { margin-top: 8px; }
.mt-2 { margin-top: 16px; }
.mb-1 { margin-bottom: 8px; }
.mb-2 { margin-bottom: 16px; }
.hidden { display: none !important; }

/* ===== PRINT STYLES ===== */
@media print {
    .filters-bar, .btn-back, .search-box .loading { display: none !important; }
    .table-container { box-shadow: none; border: 1px solid #000; }
    body { background: white; color: black; }
    .grade-badge, .status-badge, .award-badge {
        border: 1px solid currentColor;
        background: none !important;
        color: black !important;
    }
}
    </style>
</head>
<body>
<?php include 'ward_manager_header.php'; ?>

<div class="container">
    <div class="page-header">
        <div>
            <h2><i class="fas fa-eye"></i> View Ward Results</h2>
            <span class="ward-badge">
                <i class="fas fa-map-pin"></i> <?= htmlspecialchars($wm_ward) ?> Ward
            </span>
        </div>
        <a href="ward_manager_dashboard.php" class="btn-back"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
    </div>

    <?php if ($scope_warning): ?>
        <div class="debug-warning"><?= htmlspecialchars($scope_warning) ?></div>
    <?php endif; ?>

    <div class="stats-row">
        <div class="stat-card"><div class="stat-value"><?= number_format($total_results) ?></div><div class="stat-label">Total Results</div></div>
        <div class="stat-card"><div class="stat-value"><?= $schools_count ?></div><div class="stat-label">Schools in Ward</div></div>
        <div class="stat-card stat-pending"><div class="stat-value"><?= $pending_count ?></div><div class="stat-label">Pending Review</div></div>
        <div class="stat-card stat-passed"><div class="stat-value"><?= $passed_count ?></div><div class="stat-label">Passed (≥<?= PASS_THRESHOLD ?>%)</div></div>
    </div>

    <div class="filters-bar">
        <form method="GET" id="filterForm">
            <div class="filters-row">
                <div class="search-box">
                    <i class="fas fa-magnifying-glass"></i>
                    <input type="text" name="results_search" id="liveSearch" placeholder="Search student/school/talent..." value="<?= htmlspecialchars($_GET['results_search'] ?? '') ?>" autocomplete="off" aria-label="Search results">
                    <i class="fas fa-spinner fa-spin loading" id="searchLoading"></i>
                </div>
                
                <!-- 🎯 Competition Filter -->
                <select name="filter_comp" id="compFilter" class="filter-select" aria-label="Filter by competition">
                    <option value="0">All Competitions</option>
                    <?php foreach($available_comps as $comp): ?>
                        <option value="<?= (int)$comp ?>" <?= $selected_comp == $comp ? 'selected' : '' ?>>
                            Competition <?= (int)$comp ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <!-- 🎯 Year Filter -->
                <select name="filter_year" id="yearFilter" class="filter-select" aria-label="Filter by year">
                    <option value="0">All Years</option>
                    <?php foreach($available_years as $year): ?>
                        <option value="<?= (int)$year ?>" <?= $selected_year == $year ? 'selected' : '' ?>>
                            <?= (int)$year ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <select name="school_filter" id="schoolFilter" class="filter-select" aria-label="Filter by school">
                    <option value=""> All Schools</option>
                    <?php foreach($available_schools as $sch): ?>
                        <option value="<?= htmlspecialchars($sch['school_id']) ?>" <?= ($_GET['school_filter'] ?? '') === $sch['school_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sch['school_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select name="talent_filter" id="talentFilter" class="filter-select" aria-label="Filter by talent">
                    <option value=""> All Talents</option>
                    <?php foreach($available_talents as $tal): ?>
                        <option value="<?= htmlspecialchars($tal) ?>" <?= ($_GET['talent_filter'] ?? '') === $tal ? 'selected' : '' ?>>
                            <?= htmlspecialchars($tal) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select name="status_filter" id="statusFilter" class="filter-select" aria-label="Filter by status">
                    <option value="">All Status</option>
                    <option value="Pending" <?= ($_GET['status_filter'] ?? '') === 'Pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="Promoted" <?= ($_GET['status_filter'] ?? '') === 'Promoted' ? 'selected' : '' ?>>Promoted</option>
                    <option value="Not Pending" <?= ($_GET['status_filter'] ?? '') === 'Not Pending' ? 'selected' : '' ?>>Not Pending</option>
                </select>
                <?php if(!empty($_GET['results_search']) || !empty($_GET['school_filter']) || !empty($_GET['talent_filter']) || !empty($_GET['status_filter']) || $selected_comp != 0 || $selected_year != 0): ?>
                    <a href="?" class="btn-clear" title="Clear all filters"><i class="fas fa-xmark"></i> Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <?php if(!empty($grouped_results) || isset($_GET['ajax_search'])): ?>
        
        <?php if(!empty($grouped_results)): ?>
            <?php foreach($grouped_results as $comp_num => $comp_results): ?>
                <div class="competition-section">
                    <div class="competition-header">
                        <i class="fas fa-trophy"></i>
                        Competition <?= (int)$comp_num ?> 
                        <span class="badge"><?= count($comp_results) ?> result<?= count($comp_results) !== 1 ? 's' : '' ?></span>
                        <?php if($selected_year > 0): ?>
                            <span class="badge" style="background:#64748b;"><?= (int)$selected_year ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="table-container competition-table">
                        <div class="table-wrapper">
                            <table role="table" aria-label="Competition <?= (int)$comp_num ?> results">
                                <thead>
                                    <tr>
                                        <th>School</th>
                                        <th>Student</th>
                                        <th>Username</th>
                                        <th>Talent</th>
                                        <th>Score</th>
                                        <th>Grade</th>
                                        <th>GP</th>
                                        <th>Remarks</th>
                                        <th>Status</th>
                                        <th>Award</th>
                                        <th>Uploaded</th>
                                    </tr>
                                </thead>
                                <tbody class="results-body" data-comp="<?= (int)$comp_num ?>" aria-live="polite">
                                    <?php foreach($comp_results as $res): 
                                        $gradeClass = match(strtolower(($res['grade'] ?? '')[0] ?? '')) {
                                            'a' => 'grade-a', 'b' => 'grade-b', 'c' => 'grade-c', 'd' => 'grade-d', default => 'grade-f'
                                        };
                                        $statusClass = match($res['status'] ?? '') {
                                            'Pending' => 'status-pending',
                                            'Promoted' => 'status-promoted',
                                            default => 'status-not-pending'
                                        };
                                        
                                        $total_score = (int)($res['total_score'] ?? 0);
                                        $uploadDate = !empty($res['uploaded_at']) ? date('M d, Y h:i A', strtotime($res['uploaded_at'])) : '—';
                                        
                                        $isAwarded = ($total_score >= PASS_THRESHOLD);
                                        $awardText = $isAwarded ? '🏆 Awarded' : '🎖️ Not Awarded';
                                        $awardClass = $isAwarded ? 'award-yes' : 'award-no';
                                        
                                        // Handle optional columns
                                        $grade_point = isset($res['grade_point']) ? $res['grade_point'] : calculateGradePoint($res['grade'] ?? 'F');
                                        $remarks = $res['remarks'] ?? generateRemarks($total_score);
                                    ?>
                                    <tr data-username="<?= strtolower(htmlspecialchars($res['username'] ?? '')) ?>" data-name="<?= strtolower(htmlspecialchars($res['student_name'] ?? '')) ?>" data-talent="<?= strtolower(htmlspecialchars($res['talent'] ?? '')) ?>" data-school="<?= strtolower(htmlspecialchars($res['school_name'] ?? '')) ?>">
                                        <td class="school-cell"><?= htmlspecialchars($res['school_name'] ?? '—') ?></td>
                                        <td><span class="student-name"><?= htmlspecialchars($res['student_name'] ?? '—') ?></span></td>
                                        <td><span class="username-cell"><?= htmlspecialchars($res['username'] ?? '—') ?></span></td>
                                        <td><span class="talent-cell"><?= htmlspecialchars($res['talent'] ?? '—') ?></span></td>
                                        <td><strong><?= $total_score ?>%</strong></td>
                                        <td><span class="grade-badge <?= $gradeClass ?>"><?= htmlspecialchars($res['grade'] ?? '—') ?><span class="grade-point"><?= number_format($grade_point, 1) ?></span></span></td>
                                        <td><?= number_format($grade_point, 1) ?></td>
                                        <td><?= htmlspecialchars($remarks) ?></td>
                                        <td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($res['status'] ?? '—') ?></span></td>
                                        <td><span class="award-badge <?= $awardClass ?>"><?= $awardText ?></span></td>
                                        <td class="upload-info"><?= $uploadDate ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <div class="no-results-msg" role="alert">
                                <i class="fas fa-search"></i><br><br>
                                No results match "<span class="search-term"></span>"
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
        
        <?php if(empty($grouped_results) && (isset($_GET['results_search']) || $selected_comp != 0 || $selected_year != 0)): ?>
            <div style="text-align:center;padding:15px;color:var(--text-light);">
                <i class="fas fa-info-circle"></i> Try adjusting your filters.
            </div>
        <?php endif; ?>
        
        <p class="results-count" id="resultsCount" style="text-align:center;color:var(--text-light);font-size:0.95rem;margin:10px 0;" aria-live="polite">
            <?= count($all_results) ?> result<?= count($all_results) !== 1 ? 's' : '' ?> found
        </p>
        
    <?php else: ?>
        <div class="empty-state" role="status">
            <i class="fas fa-inbox"></i><br><br>
            <strong>No uploaded ward results found</strong>
            <p><?= $scope_warning ? 'Fix session scope first.' : 'Results will appear here after teachers upload student scores for schools in your ward.' ?></p>
        </div>
    <?php endif; ?>
</div>

<!-- 🔍 Live Search JavaScript -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const liveSearch = document.getElementById('liveSearch');
    const searchLoading = document.getElementById('searchLoading');
    const resultsCount = document.getElementById('resultsCount');
    const schoolFilter = document.getElementById('schoolFilter');
    const talentFilter = document.getElementById('talentFilter');
    const statusFilter = document.getElementById('statusFilter');
    const compFilter = document.getElementById('compFilter');
    const yearFilter = document.getElementById('yearFilter');
    const filterForm = document.getElementById('filterForm');
    
    let searchTimeout;
    
    // 🎯 Auto-submit when competition or year filter changes
    if(compFilter) compFilter.addEventListener('change', function() { filterForm.submit(); });
    if(yearFilter) yearFilter.addEventListener('change', function() { filterForm.submit(); });
    
    // ✅ Live Search with Debounce
    if (liveSearch) {
        liveSearch.addEventListener('input', function(e) {
            const query = e.target.value.trim();
            clearTimeout(searchTimeout);
            searchLoading?.classList.add('active');
            searchTimeout = setTimeout(function() {
                performLiveSearch(query);
            }, 300);
        });
    }
    
    // ✅ Trigger search when other filters change (except comp/year which auto-submit)
    [schoolFilter, talentFilter, statusFilter].forEach(filter => {
        if (filter) {
            filter.addEventListener('change', function() {
                const query = liveSearch ? liveSearch.value.trim() : '';
                performLiveSearch(query);
            });
        }
    });
    
    // ✅ Perform AJAX search
    function performLiveSearch(query) {
        const school = schoolFilter ? schoolFilter.value : '';
        const talent = talentFilter ? talentFilter.value : '';
        const status = statusFilter ? statusFilter.value : '';
        const comp = compFilter ? compFilter.value : '0';
        const year = yearFilter ? yearFilter.value : '0';
        
        let ajaxUrl = '?ajax_search=1&q=' + encodeURIComponent(query);
        if (school) ajaxUrl += '&school_filter=' + encodeURIComponent(school);
        if (talent) ajaxUrl += '&talent_filter=' + encodeURIComponent(talent);
        if (status) ajaxUrl += '&status_filter=' + encodeURIComponent(status);
        if (comp != '0') ajaxUrl += '&filter_comp=' + comp;
        if (year != '0') ajaxUrl += '&filter_year=' + year;
        
        fetch(ajaxUrl)
            .then(response => {
                const contentType = response.headers.get('content-type');
                if (!contentType || !contentType.includes('application/json')) {
                    throw new Error('Server returned non-JSON response');
                }
                return response.json();
            })
            .then(data => {
                searchLoading?.classList.remove('active');
                if (data.success) {
                    updateGroupedTables(data.data);
                    updateResultsCount(data.count, query);
                } else {
                    console.error('Server error:', data);
                }
            })
            .catch(error => {
                console.error('🔍 Search error:', error);
                searchLoading?.classList.remove('active');
                // Show error in first table body
                const firstBody = document.querySelector('.results-body');
                if (firstBody) {
                    firstBody.innerHTML = '<tr><td colspan="11" style="text-align:center;color:#c0392b;padding:20px;">⚠️ Error loading results. Please try again.</td></tr>';
                }
            });
    }
    
    // ✅ Update grouped tables with AJAX search results
    function updateGroupedTables(groupedData) {
        // Hide all competition sections first
        document.querySelectorAll('.competition-section').forEach(sec => sec.style.display = 'none');
        
        let totalVisible = 0;
        
        // Process each competition group
        for (const [compNum, results] of Object.entries(groupedData)) {
            const tbody = document.querySelector(`.results-body[data-comp="${compNum}"]`);
            const section = tbody?.closest('.competition-section');
            const noResultsMsg = section?.querySelector('.no-results-msg');
            const searchTermSpan = section?.querySelector('.search-term');
            
            if (!tbody) continue;
            
            if (results.length === 0) {
                // Hide this competition section if no results
                if(section) section.style.display = 'none';
                continue;
            }
            
            // Show section
            if(section) section.style.display = 'block';
            totalVisible += results.length;
            
            // Update table rows
            let html = '';
            results.forEach((r, index) => {
                html += `<tr data-username="${r.username.toLowerCase()}" data-name="${r.student_name.toLowerCase()}" data-talent="${r.talent.toLowerCase()}" data-school="${r.school_name.toLowerCase()}">
                    <td class="school-cell">${r.school_name}</td>
                    <td><span class="student-name">${r.student_name}</span></td>
                    <td><span class="username-cell">${r.username}</span></td>
                    <td><span class="talent-cell">${r.talent}</span></td>
                    <td><strong>${r.total_score}%</strong></td>
                    <td><span class="grade-badge ${r.grade_class}">${r.grade}<span class="grade-point">${r.grade_point}</span></span></td>
                    <td>${r.grade_point}</td>
                    <td>${r.remarks}</td>
                    <td><span class="status-badge ${r.status_class}">${r.status}</span></td>
                    <td><span class="award-badge ${r.award_class}">${r.award_text}</span></td>
                    <td class="upload-info">${r.uploaded_at}</td>
                </tr>`;
            });
            
            tbody.innerHTML = html;
            if(noResultsMsg) noResultsMsg.style.display = 'none';
        }
        
        // Show "no results" message if nothing matches
        if (totalVisible === 0 && liveSearch.value.trim() !== '') {
            const firstSearchTerm = document.querySelector('.search-term');
            if(firstSearchTerm) firstSearchTerm.textContent = liveSearch.value.trim();
            const firstNoResults = document.querySelector('.no-results-msg');
            if(firstNoResults) firstNoResults.style.display = 'block';
        }
    }
    
    // ✅ Update results count display
    function updateResultsCount(count, query) {
        if (resultsCount) {
            resultsCount.textContent = `${count} result${count !== 1 ? 's' : ''} found${query ? ' for "' + query + '"' : ''}`;
        }
    }
    
    // ✅ Prevent form submit on Enter in search (we use AJAX)
    if (filterForm && liveSearch) {
        filterForm.addEventListener('submit', function(e) {
            if (document.activeElement === liveSearch) {
                e.preventDefault();
                performLiveSearch(liveSearch.value.trim());
            }
        });
    }
    
    // ✅ Clear search on Escape key
    if (liveSearch) {
        liveSearch.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && this.value !== '') {
                this.value = '';
                // Reload without search param but keep filters
                const url = new URL(window.location);
                url.searchParams.delete('results_search');
                window.location.href = url.toString();
            }
        });
    }
});
</script>
</body>
</html>