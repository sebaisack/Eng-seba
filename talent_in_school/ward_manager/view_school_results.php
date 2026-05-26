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
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'ward_manager') {
    header("Location: ../login/unified_login.php?role=ward_manager");
    exit;
}

// 🔧 Fetch session data (matches unified_login.php keys)
$wm_region   = $_SESSION['region'] ?? '';
$wm_district = $_SESSION['district'] ?? '';
$wm_ward     = $_SESSION['ward'] ?? '';
$wm_name     = $_SESSION['user_name'] ?? 'Ward Manager';

$school_id = $_GET['school_id'] ?? null;

/* ===============================
   🎯 FETCH FILTER VALUES
   =============================== */
$selected_comp = isset($_GET['filter_comp']) ? (int)$_GET['filter_comp'] : 0; // 0 = all
$selected_year = isset($_GET['filter_year']) ? (int)$_GET['filter_year'] : 0; // 0 = all

// Validate competition filter (1-4 or 0)
if ($selected_comp < 0 || $selected_comp > 4) { $selected_comp = 0; }

/* ===============================
   📋 FETCH SCHOOL & AVAILABLE YEARS/COMPETITIONS
   =============================== */
$school_results = [];
$school_info = null;
$available_years = [];
$available_comps = [];

if ($school_id) {
    // ✅ Fetch school with ward verification
    $stmt = $pdo->prepare("SELECT school_name, region, district, ward FROM schools WHERE school_id = ?");
    $stmt->execute([$school_id]);
    $school_info = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // ✅ Verify school is in manager's jurisdiction
    if (!$school_info || 
        $school_info['region'] !== $wm_region || 
        $school_info['district'] !== $wm_district || 
        $school_info['ward'] !== $wm_ward) {
        die("Access denied: School not in your ward.");
    }
    
    // 🎯 Fetch available years for this school
    $yearStmt = $pdo->prepare("SELECT DISTINCT competition_year FROM results r JOIN students s ON r.student_id = s.id WHERE s.school_id = ? ORDER BY competition_year DESC");
    $yearStmt->execute([$school_id]);
    $available_years = $yearStmt->fetchAll(PDO::FETCH_COLUMN);
    
    // 🎯 Fetch available competition numbers for this school
    $compStmt = $pdo->prepare("SELECT DISTINCT competition_number FROM results r JOIN students s ON r.student_id = s.id WHERE s.school_id = ? ORDER BY competition_number ASC");
    $compStmt->execute([$school_id]);
    $available_comps = $compStmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Validate selected year against available years
    if ($selected_year != 0 && !in_array($selected_year, $available_years)) { $selected_year = 0; }
    // Validate selected comp against available comps
    if ($selected_comp != 0 && !in_array($selected_comp, $available_comps)) { $selected_comp = 0; }
    
    // ✅ Fetch results filtered by school, competition, and year
    $r_query = "SELECT r.result_id, s.student_name, s.username, s.club, r.talent_name, r.total_score, r.grade, r.status, r.uploaded_at, r.competition_number, r.competition_year
                FROM results r 
                JOIN students s ON r.student_id = s.id 
                WHERE s.school_id = ?";
    $r_params = [$school_id];
    
    // 🎯 Apply competition filter
    if ($selected_comp > 0) {
        $r_query .= " AND r.competition_number = ?";
        $r_params[] = $selected_comp;
    }
    
    // 🎯 Apply year filter
    if ($selected_year > 0) {
        $r_query .= " AND r.competition_year = ?";
        $r_params[] = $selected_year;
    }
    
    $search_r = trim($_GET['results_search'] ?? '');
    
    if (!empty($search_r)) {
        $sp = "%$search_r%";
        $r_query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR r.talent_name LIKE ?)";
        $r_params[] = $sp; $r_params[] = $sp; $r_params[] = $sp;
    }
    
    // 🎯 SORT: By competition number, then highest scores first, then by status, then by date
    $r_query .= " ORDER BY r.competition_number ASC, r.total_score DESC, r.status ASC, r.uploaded_at DESC";
    
    $stmt = $pdo->prepare($r_query);
    $stmt->execute($r_params);
    $school_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // 🎯 Group results by competition number for display
    $grouped_results = [];
    foreach ($school_results as $result) {
        $comp_num = $result['competition_number'];
        if (!isset($grouped_results[$comp_num])) {
            $grouped_results[$comp_num] = [];
        }
        $grouped_results[$comp_num][] = $result;
    }
    ksort($grouped_results); // Sort by competition number
}

/* ===============================
   🔄 AJAX LIVE SEARCH HANDLER
   =============================== */
if (isset($_GET['ajax_search']) && $_GET['ajax_search'] === '1' && $school_id) {
    header('Content-Type: application/json');
    
    $search_term = trim($_GET['q'] ?? '');
    $ajax_comp = isset($_GET['filter_comp']) ? (int)$_GET['filter_comp'] : 0;
    $ajax_year = isset($_GET['filter_year']) ? (int)$_GET['filter_year'] : 0;
    
    $ajax_query = "SELECT r.result_id, s.student_name, s.username, s.club, r.talent_name, r.total_score, r.grade, r.status, r.uploaded_at, r.competition_number, r.competition_year
                   FROM results r 
                   JOIN students s ON r.student_id = s.id 
                   WHERE s.school_id = ?";
    $ajax_params = [$school_id];
    
    // Apply competition filter
    if ($ajax_comp > 0) {
        $ajax_query .= " AND r.competition_number = ?";
        $ajax_params[] = $ajax_comp;
    }
    
    // Apply year filter
    if ($ajax_year > 0) {
        $ajax_query .= " AND r.competition_year = ?";
        $ajax_params[] = $ajax_year;
    }
    
    if (!empty($search_term)) {
        $sp = "%$search_term%";
        $ajax_query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR r.talent_name LIKE ?)";
        $ajax_params[] = $sp; $ajax_params[] = $sp; $ajax_params[] = $sp;
    }
    
    $ajax_query .= " ORDER BY r.competition_number ASC, r.total_score DESC, r.status ASC, r.uploaded_at DESC";
    $stmt = $pdo->prepare($ajax_query);
    $stmt->execute($ajax_params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $output = [];
    foreach ($results as $r) {
        $isPending = ($r['status'] === 'Pending');
        $isPromoted = ($r['status'] === 'Promoted');
        
        // Grade badge class
        $gradeClass = match(strtolower($r['grade'][0] ?? '')) {
            'a' => 'grade-a',
            'b' => 'grade-b', 
            'c' => 'grade-c',
            'd' => 'grade-d',
            default => 'grade-f'
        };
        
        // Status badge class
        $statusClass = match($r['status']) {
            'Pending' => 'status-pending',
            'Promoted' => 'status-promoted',
            default => 'status-not-pending'
        };
        
        // ✅ Award logic - Awarded if score >= 50%
        $isAwarded = ($r['total_score'] >= 50);
        $awardText = $isAwarded ? '🏆 Awarded' : '🎖️ Not Awarded';
        $awardClass = $isAwarded ? 'award-yes' : 'award-no';
        
        $output[] = [
            'result_id' => $r['result_id'],
            'student_name' => htmlspecialchars($r['student_name']),
            'username' => htmlspecialchars($r['username']),
            'club' => htmlspecialchars($r['club']),
            'talent_name' => htmlspecialchars($r['talent_name']),
            'total_score' => $r['total_score'],
            'grade' => htmlspecialchars($r['grade']),
            'grade_class' => $gradeClass,
            'status' => htmlspecialchars($r['status']),
            'status_class' => $statusClass,
            'uploaded_at' => date('M d, Y', strtotime($r['uploaded_at'])),
            'competition_number' => $r['competition_number'],
            'competition_year' => $r['competition_year'],
            'is_pending' => $isPending,
            'is_promoted' => $isPromoted,
            'award_html' => '<span class="award-badge ' . $awardClass . '">' . $awardText . '</span>'
        ];
    }
    
    // Group by competition for AJAX response
    $grouped_output = [];
    foreach ($output as $item) {
        $comp = $item['competition_number'];
        if (!isset($grouped_output[$comp])) { $grouped_output[$comp] = []; }
        $grouped_output[$comp][] = $item;
    }
    ksort($grouped_output);
    
    echo json_encode(['success' => true, 'data' => $grouped_output, 'count' => count($output)]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Results - <?= htmlspecialchars($school_info['school_name'] ?? '') ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
       /* ===== CSS VARIABLES & RESET ===== */
:root {
    --primary: #3b82f6;
    --primary-dark: #2563eb;
    --success: #10b981;
    --warning: #f59e0b;
    --danger: #ef4444;
    --info: #8b5cf6;
    
    --bg-page: #f8fafc;
    --bg-card: #ffffff;
    --bg-hover: #f1f5f9;
    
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
}

* { box-sizing: border-box; margin: 0; padding: 0; }

body {
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
    background: var(--bg-page);
    color: var(--text-primary);
    line-height: 1.5;
    font-size: 0.95rem;
}

/* ===== CONTAINER & LAYOUT ===== */
.container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
}

/* ===== PAGE HEADER ===== */
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px 0 25px;
    border-bottom: 2px solid var(--border);
    margin-bottom: 25px;
    flex-wrap: wrap;
    gap: 15px;
}

.page-header h2 {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--text-primary);
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 8px;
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

/* ===== SECTION HEADER (Filters + Search) ===== */
.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin: 0 0 25px;
    padding: 15px 20px;
    background: var(--bg-card);
    border-radius: var(--radius-md);
    box-shadow: var(--shadow-md);
    flex-wrap: wrap;
}

.section-title {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 1.1rem;
    font-weight: 600;
    color: var(--text-primary);
}

.section-title i { color: var(--primary); }

.results-count {
    font-size: 0.85rem;
    color: var(--text-light);
    font-weight: 400;
    background: var(--bg-hover);
    padding: 3px 10px;
    border-radius: 12px;
}

/* ===== FILTER GROUP ===== */
.filter-group {
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
}

.filter-select {
    padding: 10px 35px 10px 15px;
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
    min-width: 140px;
}

.filter-select:focus {
    outline: none;
    border-color: var(--border-focus);
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}

.btn-reset {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 10px 16px;
    background: var(--bg-hover);
    color: var(--text-light);
    text-decoration: none;
    border-radius: var(--radius-sm);
    font-size: 0.9rem;
    transition: var(--transition);
}

.btn-reset:hover {
    background: #e2e8f0;
    color: var(--danger);
}

/* ===== SEARCH BOX ===== */
.search-box {
    position: relative;
    display: flex;
    align-items: center;
    min-width: 280px;
    max-width: 400px;
}

.search-box input {
    width: 100%;
    padding: 10px 40px 10px 35px;
    border: 2px solid var(--border);
    border-radius: var(--radius-sm);
    font-size: 0.95rem;
    transition: var(--transition);
    background: var(--bg-card);
    color: var(--text-primary);
}

.search-box input:focus {
    outline: none;
    border-color: var(--border-focus);
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}

.search-box input::placeholder { color: var(--text-muted); }

.search-box .loading {
    position: absolute;
    right: 12px;
    color: var(--primary);
    display: none;
}

.search-box .loading.active { display: block; }

/* ===== COMPETITION SECTION ===== */
.competition-section {
    margin-bottom: 30px;
}

.competition-header {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 1.2rem;
    font-weight: 700;
    color: var(--text-primary);
    margin-bottom: 12px;
    padding-bottom: 10px;
    border-bottom: 2px solid var(--border);
}

.competition-header i { color: var(--warning); }

.badge {
    display: inline-block;
    padding: 4px 12px;
    background: var(--primary);
    color: white;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 500;
}

/* ===== TABLE STYLES ===== */
.table-wrapper {
    background: var(--bg-card);
    border-radius: var(--radius-md);
    box-shadow: var(--shadow-md);
    overflow-x: auto;
    position: relative;
}

.table-wrapper::after {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    bottom: 0;
    width: 25px;
    background: linear-gradient(to right, rgba(255,255,255,0), rgba(248,250,252,0.95));
    pointer-events: none;
    border-radius: 0 var(--radius-md) var(--radius-md) 0;
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.9rem;
    min-width: 1000px;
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
    font-size: 0.8rem;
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
}

tbody tr:hover {
    background: var(--bg-hover);
}

tbody tr:nth-child(even) { background: #fcfdfe; }
tbody tr:nth-child(even):hover { background: var(--bg-hover); }

/* ===== BADGES ===== */
.grade-badge, .status-badge, .award-badge {
    display: inline-block;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 500;
}

/* Grade Colors */
.grade-a { background: #d1fae5; color: #065f46; }
.grade-b { background: #dbeafe; color: #1e40af; }
.grade-c { background: #fef3c7; color: #92400e; }
.grade-d { background: #fee2e2; color: #991b1b; }
.grade-f { background: #f1f5f9; color: #475569; font-weight: 600; }

/* Status Colors */
.status-pending { background: #fef3c7; color: #92400e; }
.status-promoted { background: #d1fae5; color: #065f46; }
.status-not-pending { background: var(--bg-hover); color: var(--text-light); }

/* Award Colors */
.award-yes { background: #fef3c7; color: #92400e; }
.award-no { background: var(--bg-hover); color: var(--text-muted); }

/* ===== EMPTY STATE ===== */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: var(--text-light);
    background: var(--bg-card);
    border-radius: var(--radius-md);
    box-shadow: var(--shadow-md);
}

.empty-state i {
    font-size: 3rem;
    color: var(--text-muted);
    margin-bottom: 15px;
    opacity: 0.7;
}

.empty-state strong {
    color: var(--text-primary);
    display: block;
    margin-bottom: 8px;
    font-size: 1.1rem;
}

.empty-state a { color: var(--primary); text-decoration: none; font-weight: 500; }
.empty-state a:hover { text-decoration: underline; }

/* ===== NO RESULTS MESSAGE ===== */
.no-results {
    text-align: center;
    padding: 30px 20px;
    color: var(--text-light);
    background: var(--bg-hover);
}

.no-results i { font-size: 1.5rem; color: var(--text-muted); margin-bottom: 10px; }
.no-results strong { color: var(--primary); }

/* ===== BUTTONS ===== */
.btn-back {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 20px;
    background: var(--bg-hover);
    color: var(--text-primary);
    text-decoration: none;
    border-radius: var(--radius-sm);
    font-size: 0.95rem;
    font-weight: 500;
    transition: var(--transition);
}

.btn-back:hover {
    background: #e2e8f0;
    transform: translateY(-2px);
}

/* ===== RESPONSIVE DESIGN ===== */
@media (max-width: 992px) {
    .container { padding: 15px; }
    
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        padding: 15px 0 20px;
    }
    
    .section-header {
        flex-direction: column;
        align-items: stretch;
        padding: 15px;
    }
    
    .search-box {
        min-width: 100%;
        max-width: 100%;
    }
    
    .filter-select {
        width: 100%;
        min-width: auto;
    }
    
    .filter-group {
        width: 100%;
        justify-content: center;
    }
    
    table { font-size: 0.85rem; }
    th, td { padding: 12px 10px; }
}

@media (max-width: 576px) {
    .page-header h2 { font-size: 1.3rem; }
    
    .competition-header {
        font-size: 1.1rem;
        flex-wrap: wrap;
    }
    
    .badge { font-size: 0.75rem; padding: 3px 10px; }
    
    table { font-size: 0.8rem; }
    th, td { padding: 10px 8px; }
    
    .grade-badge, .status-badge, .award-badge {
        padding: 3px 10px;
        font-size: 0.75rem;
    }
}

/* ===== ACCESSIBILITY ===== */
.filter-select:focus-visible,
.search-box input:focus-visible,
.btn-reset:focus-visible,
.btn-back:focus-visible {
    outline: 2px solid var(--border-focus);
    outline-offset: 2px;
}

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: 0.01ms !important;
        transition-duration: 0.01ms !important;
    }
}

/* ===== UTILITY CLASSES ===== */
.text-center { text-align: center; }
.font-mono { font-family: monospace; }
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
    </style>
</head>
<body>
<?php include 'ward_manager_header.php'; ?>

<div class="container">
    <div class="page-header">
        <div>
            <h2><i class="fas fa-clipboard-list"></i> <?= htmlspecialchars($school_info['school_name'] ?? 'Select a School') ?></h2>
            <span class="ward-badge">
                <i class="fas fa-map-pin"></i> 
                <?= htmlspecialchars($wm_ward) ?> Ward, <?= htmlspecialchars($wm_district) ?> District
            </span>
        </div>
       <!-- <a href="ward_manager_dashboard.php" class="btn-back"><i class="fas fa-arrow-left"></i> Back to Schools</a>-->
    </div>

    <?php if($school_info): ?>
        
        <!-- 🔍 FILTERS + LIVE SEARCH -->
        <div class="section-header">
            <div class="section-title">
                <i class="fas fa-users"></i> Student Results
                <span class="results-count" id="resultsCount">(<?= count($school_results) ?> found)</span>
            </div>
            
            <form method="GET" class="filter-group" id="filterForm">
                <input type="hidden" name="school_id" value="<?= htmlspecialchars($school_id) ?>">
                
                <!-- 🎯 Competition Filter -->
                <select name="filter_comp" class="filter-select" id="compFilter">
                    <option value="0">All Competitions</option>
                    <?php foreach($available_comps as $comp): ?>
                        <option value="<?= $comp ?>" <?= $selected_comp == $comp ? 'selected' : '' ?>>
                            Competition <?= $comp ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <!-- 🎯 Year Filter -->
                <select name="filter_year" class="filter-select" id="yearFilter">
                    <option value="0">All Years</option>
                    <?php foreach($available_years as $year): ?>
                        <option value="<?= $year ?>" <?= $selected_year == $year ? 'selected' : '' ?>>
                            <?= $year ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <!-- Reset Button -->
                <?php if($selected_comp != 0 || $selected_year != 0 || !empty($_GET['results_search'])): ?>
                    <a href="?school_id=<?= htmlspecialchars($school_id) ?>" class="btn-reset"><i class="fas fa-times"></i> Reset</a>
                <?php endif; ?>
            </form>
            
            <div class="search-box">
                <i class="fas fa-search" style="margin-right:8px;color:var(--text-light);"></i>
                <input type="text" id="liveSearch" placeholder="Search by name, username or talent..." value="<?= htmlspecialchars($_GET['results_search'] ?? '') ?>" autocomplete="off">
                <i class="fas fa-spinner fa-spin loading" id="searchLoading"></i>
            </div>
        </div>

        <!-- ✅ RESULTS TABLES GROUPED BY COMPETITION -->
        <?php if(!empty($grouped_results) || !empty($_GET['results_search'])): ?>
            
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
                        <div class="table-wrapper competition-table">
                            <table>
                                <thead>
                                    <tr>
                                        <th style="width:50px;text-align:center;">#</th>
                                        <th>Student</th>
                                        <th>Username</th>
                                        <th>Club</th>
                                        <th>Talent</th>
                                        <th>Score</th>
                                        <th>Grade</th>
                                        <th>Status</th>
                                        <th>Award</th>
                                        <th>Uploaded</th>
                                    </tr>
                                </thead>
                                <tbody class="results-body" data-comp="<?= (int)$comp_num ?>">
                                    <?php $counter = 1; foreach($comp_results as $r): 
                                        $isPending = ($r['status'] === 'Pending');
                                        $isPromoted = ($r['status'] === 'Promoted');
                                        
                                        $gradeClass = match(strtolower($r['grade'][0] ?? '')) {
                                            'a' => 'grade-a',
                                            'b' => 'grade-b', 
                                            'c' => 'grade-c',
                                            'd' => 'grade-d',
                                            default => 'grade-f'
                                        };
                                        
                                        $statusClass = match($r['status']) {
                                            'Pending' => 'status-pending',
                                            'Promoted' => 'status-promoted',
                                            default => 'status-not-pending'
                                        };
                                        
                                        // ✅ Award logic - Awarded if score >= 50%
                                        $isAwarded = ($r['total_score'] >= 50);
                                        $awardText = $isAwarded ? '🏆 Awarded' : '🎖️ Not Awarded';
                                        $awardClass = $isAwarded ? 'award-yes' : 'award-no';
                                    ?>
                                    <tr data-username="<?= strtolower(htmlspecialchars($r['username'])) ?>" data-name="<?= strtolower(htmlspecialchars($r['student_name'])) ?>" data-talent="<?= strtolower(htmlspecialchars($r['talent_name'])) ?>">
                                        <td style="text-align:center;font-weight:600;"><?= $counter++ ?></td>
                                        <td><strong><?= htmlspecialchars($r['student_name']) ?></strong></td>
                                        <td style="font-family:monospace;color:#2563eb"><?= htmlspecialchars($r['username']) ?></td>
                                        <td><?= htmlspecialchars($r['club']) ?></td>
                                        <td><?= htmlspecialchars($r['talent_name']) ?></td>
                                        <td><strong><?= $r['total_score'] ?>%</strong></td>
                                        <td><span class="grade-badge <?= $gradeClass ?>"><?= htmlspecialchars($r['grade']) ?></span></td>
                                        <td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($r['status']) ?></span></td>
                                        <td><span class="award-badge <?= $awardClass ?>"><?= $awardText ?></span></td>
                                        <td style="color:var(--text-light);font-size:0.85rem;"><?= date('M d, Y', strtotime($r['uploaded_at'])) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <div class="no-results" style="display:none;">
                                <i class="fas fa-search"></i><br><br>
                                No students match "<strong id="searchTerm"></strong>"
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            
            <?php if(empty($grouped_results) && !empty($_GET['results_search'])): ?>
                <div style="text-align:center;padding:15px;color:var(--text-light);">
                    <i class="fas fa-info-circle"></i> Try different search terms.
                </div>
            <?php endif; ?>
            
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-clipboard-list"></i><br><br>
                <strong>No results found</strong><br>
                <?php if(!empty($_GET['results_search']) || $selected_comp != 0 || $selected_year != 0): ?>
                    Try adjusting your filters, or <a href="?school_id=<?= htmlspecialchars($school_id) ?>" style="color:var(--primary);">clear all filters</a>.
                <?php else: ?>
                    No assessments uploaded yet for this school.
                <?php endif; ?>
            </div>
        <?php endif; ?>
        
    <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-exclamation-triangle"></i><br><br>
            <strong>Invalid School</strong><br>
            <a href="ward_manager_dashboard.php" class="btn-back" style="margin-top:10px;">Back to Dashboard</a>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const liveSearch = document.getElementById('liveSearch');
    const searchLoading = document.getElementById('searchLoading');
    const resultsCount = document.getElementById('resultsCount');
    const schoolId = new URLSearchParams(window.location.search).get('school_id');
    const compFilter = document.getElementById('compFilter');
    const yearFilter = document.getElementById('yearFilter');
    const filterForm = document.getElementById('filterForm');
    
    console.log('🔍 View-only results page loaded for school:', schoolId);
    
    // 🎯 Auto-submit when filters change
    if(compFilter) compFilter.addEventListener('change', function() { filterForm.submit(); });
    if(yearFilter) yearFilter.addEventListener('change', function() { filterForm.submit(); });
    
    // 🔄 LIVE SEARCH FUNCTIONALITY (View Only - No Actions)
    let searchTimeout;
    if(liveSearch) {
        liveSearch.addEventListener('input', function(e) {
            const query = e.target.value.trim();
            
            clearTimeout(searchTimeout);
            searchLoading.classList.add('active');
            
            searchTimeout = setTimeout(function() {
                // If empty search, reload page without search param but keep filters
                if (query === '') {
                    let url = '?school_id=' + encodeURIComponent(schoolId);
                    const comp = compFilter?.value || '0';
                    const year = yearFilter?.value || '0';
                    if(comp != '0') url += '&filter_comp=' + comp;
                    if(year != '0') url += '&filter_year=' + year;
                    window.location.href = url;
                    return;
                }
                
                let ajaxUrl = '?ajax_search=1&school_id=' + encodeURIComponent(schoolId) + '&q=' + encodeURIComponent(query);
                
                // Add current filter values to AJAX request
                const comp = compFilter?.value || '0';
                const year = yearFilter?.value || '0';
                if(comp != '0') ajaxUrl += '&filter_comp=' + comp;
                if(year != '0') ajaxUrl += '&filter_year=' + year;
                
                fetch(ajaxUrl)
                    .then(response => response.json())
                    .then(data => {
                        searchLoading.classList.remove('active');
                        if (data.success) {
                            updateGroupedResults(data.data);
                            // Update count
                            if(resultsCount) {
                                resultsCount.textContent = '(' + data.count + ' found)';
                            }
                        }
                    })
                    .catch(error => {
                        console.error('🔍 Search error:', error);
                        searchLoading.classList.remove('active');
                        alert('⚠️ Error loading results. Please try again.');
                    });
            }, 300);
        });
    }
    
    // Update grouped tables with AJAX results
    function updateGroupedResults(groupedData) {
        // Hide all competition sections first
        document.querySelectorAll('.competition-section').forEach(sec => sec.style.display = 'none');
        
        let totalVisible = 0;
        
        // Process each competition group
        for (const [compNum, results] of Object.entries(groupedData)) {
            const tbody = document.querySelector(`.results-body[data-comp="${compNum}"]`);
            const section = tbody?.closest('.competition-section');
            const noResultsMsg = section?.querySelector('.no-results');
            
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
                html += `<tr data-username="${r.username.toLowerCase()}" data-name="${r.student_name.toLowerCase()}" data-talent="${r.talent_name.toLowerCase()}">
                    <td style="text-align:center;font-weight:600;">${index + 1}</td>
                    <td><strong>${r.student_name}</strong></td>
                    <td style="font-family:monospace;color:#2563eb">${r.username}</td>
                    <td>${r.club}</td>
                    <td>${r.talent_name}</td>
                    <td><strong>${r.total_score}%</strong></td>
                    <td><span class="grade-badge ${r.grade_class}">${r.grade}</span></td>
                    <td><span class="status-badge ${r.status_class}">${r.status}</span></td>
                    <td>${r.award_html}</td>
                    <td style="color:var(--text-light);font-size:0.85rem;">${r.uploaded_at}</td>
                </tr>`;
            });
            
            tbody.innerHTML = html;
            if(noResultsMsg) noResultsMsg.style.display = 'none';
        }
        
        // Show "no results" message if nothing matches
        if (totalVisible === 0 && liveSearch.value.trim() !== '') {
            const searchTerm = document.getElementById('searchTerm');
            if(searchTerm) searchTerm.textContent = liveSearch.value.trim();
            const firstNoResults = document.querySelector('.no-results');
            if(firstNoResults) firstNoResults.style.display = 'block';
        }
    }
    
    // Clear search on Escape key
    if(liveSearch) {
        liveSearch.addEventListener('keydown', function(e) {
            if(e.key === 'Escape' && this.value !== '') {
                this.value = '';
                // Reload with current filters but no search
                let url = '?school_id=' + encodeURIComponent(schoolId);
                const comp = compFilter?.value || '0';
                const year = yearFilter?.value || '0';
                if(comp != '0') url += '&filter_comp=' + comp;
                if(year != '0') url += '&filter_year=' + year;
                window.location.href = url;
            }
        });
    }
});
</script>
</body>
</html>