<?php
session_start();

// 🔐 SESSION TIMEOUT: 2 minutes (120 seconds)
$session_timeout = 120;

// Check if session has expired due to inactivity
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $session_timeout)) {
    session_unset();
    session_destroy();
    header("Location: /talent_in_school/login/unified_login.php?role=district_manager&error=session_expired");
    exit;
}

// Update last activity timestamp
$_SESSION['last_activity'] = time();

include "../component/connect.php";

// ✅ Only District Manager can access
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'district_manager') {
    header("Location: ../login/unified_login.php?role=district_manager");
    exit;
}

// ✅ Normalize session data (trim + lowercase for consistency)
$dm_region   = trim(strtolower($_SESSION['region'] ?? ''));
$dm_district = trim(strtolower($_SESSION['district'] ?? ''));
$dm_name     = $_SESSION['user_name'] ?? 'District Manager';

// ✅ Get filter values from GET/POST with sanitization
$selected_year = isset($_GET['filter_year']) ? (int)$_GET['filter_year'] : (int)date('Y');
$selected_comp = isset($_GET['filter_comp']) ? (int)$_GET['filter_comp'] : 0; // 0 = all competitions

// Validate competition filter (1-4 or 0 for all)
if ($selected_comp < 0 || $selected_comp > 4) {
    $selected_comp = 0;
}

$school_id = $_GET['school_id'] ?? null;
$promo_success = '';
$promo_error   = '';
$undo_success  = '';
$undo_error    = '';

/* ===============================
   🔄 HANDLE UNDO PROMOTION (POST)
   =============================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'undo_promote') {
    $result_id = (int)($_POST['result_id'] ?? 0);
    $target_school = $_POST['school_id'] ?? '';
    
    // Verify ownership with normalized comparison
    $stmt = $pdo->prepare("SELECT id, region, district FROM schools WHERE school_id = ?");
    $stmt->execute([$target_school]);
    $school_check = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $school_region = trim(strtolower($school_check['region'] ?? ''));
    $school_district = trim(strtolower($school_check['district'] ?? ''));
    
    if (!$school_check || $school_region !== $dm_region || $school_district !== $dm_district) {
        error_log("Undo failed: School ownership verification failed");
        $undo_error = "❌ Access denied: Invalid school.";
    } elseif ($result_id <= 0) {
        $undo_error = "❌ Invalid result ID.";
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE results SET status = 'Pending' WHERE result_id = ? AND status = 'Promoted'");
            $stmt->execute([$result_id]);
            
            if ($stmt->rowCount() > 0) {
                $undo_success = "✅ Student status reverted to 'Pending'.";
            } else {
                $undo_error = "❌ Could not revert: Result not found or already pending.";
            }
            
            $redirect = "view_school_results.php?school_id=" . urlencode($target_school);
            if ($undo_success) $redirect .= "&undo_success=1";
            if ($undo_error) $redirect .= "&undo_error=1";
            if (!empty($_GET['results_search'])) $redirect .= "&results_search=" . urlencode($_GET['results_search']);
            if (!empty($_GET['date_from'])) $redirect .= "&date_from=" . urlencode($_GET['date_from']);
            if (!empty($_GET['date_to'])) $redirect .= "&date_to=" . urlencode($_GET['date_to']);
            if (!empty($_GET['filter_year'])) $redirect .= "&filter_year=" . (int)$_GET['filter_year'];
            if (!empty($_GET['filter_comp'])) $redirect .= "&filter_comp=" . (int)$_GET['filter_comp'];
            
            header("Location: $redirect");
            exit;
        } catch (PDOException $e) {
            error_log("Undo promotion DB error: " . $e->getMessage());
            $undo_error = "❌ Database error: " . htmlspecialchars($e->getMessage());
        }
    }
}

/* ===============================
   📦 HANDLE PROMOTION (POST)
   =============================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'promote') {
    $selected_ids = $_POST['promote_ids'] ?? [];
    $target_school = $_POST['school_id'] ?? '';
    
    // Verify ownership with normalized comparison
    $stmt = $pdo->prepare("SELECT id, region, district FROM schools WHERE school_id = ?");
    $stmt->execute([$target_school]);
    $school_check = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $school_region = trim(strtolower($school_check['region'] ?? ''));
    $school_district = trim(strtolower($school_check['district'] ?? ''));
    
    if (!$school_check || $school_region !== $dm_region || $school_district !== $dm_district) {
        error_log("Promotion failed: School ownership verification failed");
        $promo_error = "❌ Access denied: Invalid school.";
    } elseif (empty($selected_ids)) {
        $promo_error = "❌ No students selected.";
    } else {
        try {
            $placeholders = implode(',', array_fill(0, count($selected_ids), '?'));
            $sql = "UPDATE results SET status = 'Promoted' WHERE result_id IN ($placeholders) AND status = 'Pending'";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($selected_ids);
            
            $count = $stmt->rowCount();
            $promo_success = "✅ $count student(s) successfully promoted!";
            
            $redirect = "view_school_results.php?school_id=" . urlencode($target_school) . "&promo_success=1&count=$count";
            if (!empty($_GET['results_search'])) $redirect .= "&results_search=" . urlencode($_GET['results_search']);
            if (!empty($_GET['date_from'])) $redirect .= "&date_from=" . urlencode($_GET['date_from']);
            if (!empty($_GET['date_to'])) $redirect .= "&date_to=" . urlencode($_GET['date_to']);
            if (!empty($_GET['filter_year'])) $redirect .= "&filter_year=" . (int)$_GET['filter_year'];
            if (!empty($_GET['filter_comp'])) $redirect .= "&filter_comp=" . (int)$_GET['filter_comp'];
            
            header("Location: $redirect");
            exit;
        } catch (PDOException $e) {
            error_log("Promotion DB error: " . $e->getMessage());
            $promo_error = "❌ Database error: " . htmlspecialchars($e->getMessage());
        }
    }
}

// Show success/error messages after redirect
if (isset($_GET['promo_success'])) {
    $promo_success = "✅ " . (int)($_GET['count'] ?? 0) . " student(s) successfully promoted!";
}
if (isset($_GET['undo_success'])) {
    $undo_success = "✅ Student status reverted to 'Pending'.";
}
if (isset($_GET['undo_error']) && empty($undo_error)) {
    $undo_error = "❌ Could not revert status.";
}

/* ===============================
   📋 FETCH SCHOOL & RESULTS GROUPED BY COMPETITION
   ✅ ONLY fetches students from the SPECIFIC school_id
   =============================== */
$school_info = null;
$competitions_data = [];
$available_years = [];

if ($school_id) {
    $stmt = $pdo->prepare("SELECT school_id, school_name, region, district FROM schools WHERE school_id = ?");
    $stmt->execute([$school_id]);
    $school_info = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($school_info) {
        // ✅ Normalize DB values for comparison
        $db_region = trim(strtolower($school_info['region'] ?? ''));
        $db_district = trim(strtolower($school_info['district'] ?? ''));
        
        // ✅ Robust access check - block if school not in manager's district
        if ($db_region !== $dm_region || $db_district !== $dm_district) {
            error_log("Access denied: School not in manager's district");
            die("Access denied: School not in your district.");
        }
        
        // 🎯 Fetch available years for this school's results
        $yearStmt = $pdo->prepare("
            SELECT DISTINCT r.competition_year 
            FROM results r 
            JOIN students s ON r.student_id = s.id 
            WHERE s.school_id = ? 
            ORDER BY r.competition_year DESC
        ");
        $yearStmt->execute([$school_id]);
        $available_years = $yearStmt->fetchAll(PDO::FETCH_COLUMN);
        
        // If no years found, use current year as fallback
        if (empty($available_years)) {
            $available_years = [date('Y')];
        }
        
        // Validate selected year against available years
        if (!in_array($selected_year, $available_years)) {
            $selected_year = $available_years[0];
        }
    } else {
        error_log("School not found: school_id=$school_id");
        die("Access denied: School not found.");
    }
    
    // Fetch results with competition and year filters
    $search_r = trim($_GET['results_search'] ?? '');
    $date_from = trim($_GET['date_from'] ?? '');
    $date_to   = trim($_GET['date_to'] ?? '');
    
    // Determine which competitions to fetch
    $competitions_to_fetch = ($selected_comp > 0 && $selected_comp <= 4) ? [$selected_comp] : [1, 2, 3, 4];
    
    foreach ($competitions_to_fetch as $comp) {
        $r_query = "SELECT r.result_id, s.student_name, s.username, s.club, r.talent_name, r.total_score, r.grade, r.status, r.uploaded_at, r.competition_number, r.competition_year
                    FROM results r 
                    JOIN students s ON r.student_id = s.id 
                    WHERE s.school_id = ? 
                    AND r.competition_number = ? 
                    AND r.competition_year = ?";
        $r_params = [$school_id, $comp, $selected_year];
        
        if ($date_from && $date_to) {
            $r_query .= " AND DATE(r.uploaded_at) BETWEEN ? AND ?";
            $r_params[] = $date_from; $r_params[] = $date_to;
        } elseif ($date_from) {
            $r_query .= " AND DATE(r.uploaded_at) >= ?";
            $r_params[] = $date_from;
        } elseif ($date_to) {
            $r_query .= " AND DATE(r.uploaded_at) <= ?";
            $r_params[] = $date_to;
        }
        
        if (!empty($search_r)) {
            $sp = "%$search_r%";
            $r_query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR r.talent_name LIKE ?)";
            $r_params[] = $sp; $r_params[] = $sp; $r_params[] = $sp;
        }
        
        $r_query .= " ORDER BY r.total_score DESC, r.status ASC, r.uploaded_at DESC";
        $stmt = $pdo->prepare($r_query);
        $stmt->execute($r_params);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Only store if there are results for this competition
        if (!empty($results)) {
            $competitions_data[$comp] = $results;
        }
    }
}

/* ===============================
   🔄 AJAX LIVE SEARCH HANDLER
   ✅ Re-verifies school ownership + fetches ONLY that school's students
   ✅ Updated to support Competition and Year filters
   =============================== */
if (isset($_GET['ajax_search']) && $_GET['ajax_search'] === '1' && $school_id) {
    header('Content-Type: application/json');
    
    // ✅ Re-verify school ownership for AJAX requests (defense in depth)
    $stmt = $pdo->prepare("SELECT region, district FROM schools WHERE school_id = ?");
    $stmt->execute([$school_id]);
    $ajax_school = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$ajax_school || 
        trim(strtolower($ajax_school['region'])) !== $dm_region || 
        trim(strtolower($ajax_school['district'])) !== $dm_district) {
        echo json_encode(['success' => false, 'error' => 'Access denied']);
        exit;
    }
    
    $search_term = trim($_GET['q'] ?? '');
    $date_from = trim($_GET['date_from'] ?? '');
    $date_to   = trim($_GET['date_to'] ?? '');
    $ajax_year = isset($_GET['filter_year']) ? (int)$_GET['filter_year'] : (int)date('Y');
    $ajax_comp = isset($_GET['filter_comp']) ? (int)$_GET['filter_comp'] : 0;
    
    // ✅ CRITICAL: WHERE s.school_id = ? ensures ONLY this school's students
    $ajax_query = "SELECT r.result_id, s.student_name, s.username, s.club, r.talent_name, r.total_score, r.grade, r.status, r.uploaded_at, r.competition_number, r.competition_year
                   FROM results r 
                   JOIN students s ON r.student_id = s.id 
                   WHERE s.school_id = ? 
                   AND r.competition_year = ?";
    $ajax_params = [$school_id, $ajax_year];
    
    // Apply competition filter if specified
    if ($ajax_comp > 0 && $ajax_comp <= 4) {
        $ajax_query .= " AND r.competition_number = ?";
        $ajax_params[] = $ajax_comp;
    }
    
    if ($date_from && $date_to) {
        $ajax_query .= " AND DATE(r.uploaded_at) BETWEEN ? AND ?";
        $ajax_params[] = $date_from; $ajax_params[] = $date_to;
    } elseif ($date_from) {
        $ajax_query .= " AND DATE(r.uploaded_at) >= ?";
        $ajax_params[] = $date_from;
    } elseif ($date_to) {
        $ajax_query .= " AND DATE(r.uploaded_at) <= ?";
        $ajax_params[] = $date_to;
    }
    
    if (!empty($search_term)) {
        $sp = "%$search_term%";
        $ajax_query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR r.talent_name LIKE ?)";
        $ajax_params[] = $sp; $ajax_params[] = $sp; $ajax_params[] = $sp;
    }
    
    $ajax_query .= " ORDER BY r.competition_number ASC, r.total_score DESC, r.status ASC";
    $stmt = $pdo->prepare($ajax_query);
    $stmt->execute($ajax_params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $output = [];
    foreach ($results as $r) {
        $isPending = ($r['status'] === 'Pending');
        $isPromoted = ($r['status'] === 'Promoted');
        $gradeClass = match(strtolower($r['grade'][0] ?? '')){'a'=>'grade-a','b'=>'grade-b','c'=>'grade-c','d'=>'grade-d',default=>'grade-f'};
        $statusClass = match($r['status']){'Pending'=>'status-pending','Promoted'=>'status-promoted',default=>'status-not-pending'};
        $isAwarded = ($r['total_score'] >= 50);
        $awardText = $isAwarded ? '🏆 Awarded' : '🎖️ Not Awarded';
        $awardClass = $isAwarded ? 'award-yes' : 'award-no';
        $undoBtnHtml = $isPromoted 
            ? '<button type="button" class="btn-undo" data-result-id="'.$r['result_id'].'" data-student="'.htmlspecialchars($r['student_name'], ENT_QUOTES).'"><i class="fas fa-undo"></i></button>'
            : '<span style="color:#cbd5e1;">—</span>';
        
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
            'checkbox_html' => $isPending ? '<input type="checkbox" name="promote_ids[]" value="'.$r['result_id'].'" class="promote-check">' : '<span style="color:#cbd5e1;">—</span>',
            'award_html' => '<span class="award-badge ' . $awardClass . '">' . $awardText . '</span>',
            'undo_btn_html' => $undoBtnHtml
        ];
    }
    
    echo json_encode(['success' => true, 'data' => $output, 'count' => count($output)]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Results - <?= htmlspecialchars($school_info['school_name'] ?? '') ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
       /* ===== CSS VARIABLES ===== */
:root {
    --primary: #3b82f6;
    --primary-dark: #1e40af;
    --success: #22c55e;
    --success-dark: #16a34a;
    --warning: #f59e0b;
    --warning-dark: #d97706;
    --danger: #ef4444;
    --danger-dark: #dc2626;
    --dark: #1e293b;
    --light: #f8fafc;
    --border: #e2e8f0;
    --text: #334155;
    --text-light: #64748b;
    --text-muted: #94a3b8;
    --shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
    --shadow-lg: 0 8px 25px rgba(0, 0, 0, 0.12);
    --radius: 10px;
    --radius-sm: 6px;
    --transition: all 0.2s ease;
    --sidebar-width: 260px;
    --navbar-height: 65px;
}

/* ===== BASE RESET ===== */
* { box-sizing: border-box; margin: 0; padding: 0; }
html, body {
    font-family: 'Segoe UI', system-ui, -apple-system, Arial, sans-serif;
    background: #f4f6f9;
    color: var(--text);
    line-height: 1.5;
    min-height: 100vh;
    overflow-x: hidden;
    width: 100%;
    max-width: 100vw;
}
body { padding-top: var(--navbar-height); }
.container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
    width: 100%;
    transition: margin-left 0.3s ease;
}

/* ===== PAGE HEADER ===== */
.page-header {
    background: white;
    padding: 18px 24px;
    border-radius: var(--radius);
    margin-bottom: 20px;
    box-shadow: var(--shadow);
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
}
.page-header h2 {
    font-size: 1.35rem;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 10px;
    font-weight: 600;
}
.page-header h2 i { color: var(--primary); }

/* ===== ALERT MESSAGES ===== */
.alert-msg {
    padding: 12px 18px;
    border-radius: var(--radius-sm);
    margin-bottom: 15px;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 8px;
    animation: slideDown 0.25s ease;
}
@keyframes slideDown {
    from { opacity: 0; transform: translateY(-8px); }
    to { opacity: 1; transform: translateY(0); }
}
.alert-success {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #86efac;
}
.alert-error {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fca5a5;
}
.alert-msg i { font-size: 1.1rem; }

/* ===== SEARCH BOX ===== */
.search-box {
    display: flex;
    align-items: center;
    background: var(--light);
    border: 2px solid var(--border);
    border-radius: var(--radius-sm);
    padding: 8px 14px;
    transition: var(--transition);
    min-width: 200px;
    flex: 1;
    max-width: 400px;
}
.search-box:focus-within {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}
.search-box i { color: var(--text-light); margin-right: 6px; }
.search-box input {
    border: none;
    outline: none;
    background: transparent;
    font-size: 0.95rem;
    width: 100%;
    color: var(--text);
    padding: 4px 0;
}
.search-box input::placeholder { color: var(--text-light); }
.search-box .loading {
    display: none;
    color: var(--primary);
    margin-left: 8px;
    animation: spin 1s linear infinite;
}
.search-box .loading.active { display: inline-block; }
@keyframes spin { 100% { transform: rotate(360deg); } }

/* ===== FILTER SELECTS ===== */
.filter-select {
    padding: 10px 35px 10px 14px;
    border: 2px solid var(--border);
    border-radius: var(--radius-sm);
    font-size: 0.9rem;
    background: white;
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 12px center;
    background-size: 16px;
    cursor: pointer;
    transition: var(--transition);
    min-width: 130px;
}
.filter-select:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}

/* ===== SECTION HEADER ===== */
.section-header {
    background: white;
    padding: 14px 20px;
    border-radius: var(--radius);
    margin-bottom: 18px;
    box-shadow: var(--shadow);
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

/* ===== COMPETITION SECTION ===== */
.comp-section-title {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px 20px;
    background: linear-gradient(135deg, var(--primary), var(--primary-dark));
    color: white;
    border-radius: var(--radius) var(--radius) 0 0;
    font-weight: 600;
    font-size: 1.05rem;
}
.comp-section-title i { font-size: 1.15rem; }
.comp-badge {
    background: rgba(255, 255, 255, 0.2);
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.85rem;
    margin-left: auto;
    font-weight: 500;
}

/* ===== ACTION BAR ===== */
.action-bar {
    background: white;
    padding: 12px 20px;
    border-radius: 0 0 var(--radius) var(--radius);
    margin-bottom: 20px;
    box-shadow: var(--shadow);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    border: 1px solid var(--border);
    border-top: none;
}
.action-bar label {
    display: flex;
    align-items: center;
    gap: 5px;
    font-weight: 500;
    cursor: pointer;
    font-size: 0.9rem;
    color: var(--text);
}
.action-bar input[type="checkbox"] {
    width: 16px;
    height: 16px;
    cursor: pointer;
    accent-color: var(--primary);
}

/* ===== BUTTONS ===== */
.btn-promote {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 10px 20px;
    background: linear-gradient(135deg, var(--success), var(--success-dark));
    color: white;
    border: none;
    border-radius: var(--radius-sm);
    font-weight: 600;
    font-size: 0.9rem;
    cursor: pointer;
    transition: var(--transition);
}
.btn-promote:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(34, 197, 94, 0.3);
}
.btn-promote:disabled {
    background: var(--text-muted);
    cursor: not-allowed;
    opacity: 0.7;
}
.btn-undo {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    background: var(--light);
    color: var(--text-light);
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    cursor: pointer;
    transition: var(--transition);
    font-size: 0.9rem;
}
.btn-undo:hover {
    background: var(--primary);
    color: white;
    border-color: var(--primary);
    transform: translateY(-1px);
}
.btn-back {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 18px;
    background: var(--light);
    color: var(--text);
    text-decoration: none;
    border-radius: var(--radius-sm);
    font-weight: 500;
    font-size: 0.9rem;
    transition: var(--transition);
    border: 1px solid var(--border);
}
.btn-back:hover {
    background: var(--primary);
    color: white;
    border-color: var(--primary);
    transform: translateY(-2px);
}
.btn-filter {
    padding: 10px 18px;
    background: var(--primary);
    color: white;
    border: none;
    border-radius: var(--radius-sm);
    font-weight: 500;
    cursor: pointer;
    transition: var(--transition);
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.btn-filter:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
}
.btn-clear {
    padding: 10px 18px;
    background: var(--light);
    color: var(--text);
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    font-weight: 500;
    text-decoration: none;
    transition: var(--transition);
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.btn-clear:hover {
    background: var(--border);
    color: var(--danger);
    border-color: var(--danger);
}

/* ===== TABLE WRAPPER & TABLE ===== */
.table-wrapper {
    background: white;
    border-radius: 0 0 var(--radius) var(--radius);
    box-shadow: var(--shadow);
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    width: 100%;
    border: 1px solid var(--border);
    border-top: none;
}
table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1000px;
    font-size: 0.92rem;
}
thead {
    background: var(--light);
    position: sticky;
    top: 0;
    z-index: 10;
}
th, td {
    padding: 13px 16px;
    text-align: left;
    border-bottom: 1px solid var(--border);
    vertical-align: middle;
}
th {
    font-weight: 600;
    color: var(--dark);
    text-transform: uppercase;
    font-size: 0.78rem;
    letter-spacing: 0.4px;
}
tbody tr { transition: var(--transition); }
tbody tr:hover { background: var(--light); }
tbody tr:last-child td { border-bottom: none; }

/* ===== GRADE BADGES ===== */
.grade-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 5px 14px;
    border-radius: 20px;
    font-weight: 600;
    font-size: 0.85rem;
    min-width: 42px;
}
.grade-a { background: #dcfce7; color: #166534; }
.grade-b { background: #dbeafe; color: #1e40af; }
.grade-c { background: #fef3c7; color: #92400e; }
.grade-d { background: #fee2e2; color: #991b1b; }
.grade-f { background: #f1f5f9; color: #475569; }

/* ===== STATUS BADGES ===== */
.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 14px;
    border-radius: 20px;
    font-weight: 500;
    font-size: 0.85rem;
}
.status-pending {
    background: #fef3c7;
    color: #92400e;
}
.status-pending::before {
    content: '';
    width: 8px;
    height: 8px;
    background: #f59e0b;
    border-radius: 50%;
    animation: pulse-dot 2s infinite;
}
.status-promoted {
    background: linear-gradient(135deg, #22c55e, #16a34a);
    color: white;
    font-weight: 600;
}
.status-promoted::before {
    content: '✓';
    font-weight: bold;
}
.status-not-pending {
    background: var(--light);
    color: var(--text-light);
}
@keyframes pulse-dot {
    0%, 100% { opacity: 1; transform: scale(1); }
    50% { opacity: 0.6; transform: scale(0.9); }
}

/* ===== AWARD BADGES ===== */
.award-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 10px;
    border-radius: 16px;
    font-size: 0.82rem;
    font-weight: 500;
}
.award-yes {
    background: #fef3c7;
    color: #92400e;
}
.award-no {
    background: var(--light);
    color: var(--text-light);
}

/* ===== CHECKBOX STYLES ===== */
input[type="checkbox"] {
    width: 17px;
    height: 17px;
    cursor: pointer;
    accent-color: var(--primary);
    border: 2px solid var(--border);
    border-radius: 4px;
    transition: var(--transition);
}
input[type="checkbox"]:checked {
    background: var(--primary);
    border-color: var(--primary);
}

/* ===== EMPTY STATE ===== */
.empty-state {
    background: white;
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    padding: 50px 30px;
    text-align: center;
    color: var(--text-light);
}
.empty-state i {
    font-size: 3rem;
    color: var(--primary);
    margin-bottom: 20px;
    opacity: 0.7;
}
.empty-state strong {
    display: block;
    color: var(--dark);
    font-size: 1.1rem;
    margin-bottom: 8px;
}
.empty-state p { margin: 10px 0; }
.empty-state a {
    color: var(--primary);
    text-decoration: none;
    font-weight: 500;
}
.empty-state a:hover { text-decoration: underline; }

/* ===== NO RESULTS MESSAGE ===== */
.no-results {
    text-align: center;
    padding: 40px 20px;
    color: var(--text-light);
    background: white;
    border-radius: var(--radius);
    box-shadow: var(--shadow);
}
.no-results i {
    font-size: 2.5rem;
    color: var(--primary);
    margin-bottom: 15px;
    opacity: 0.7;
}

/* ===== MODAL OVERLAY ===== */
.modal-overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 9999;
    align-items: center;
    justify-content: center;
    animation: fadeIn 0.2s ease;
    backdrop-filter: blur(3px);
}
.modal-overlay.active { display: flex; }
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }

/* ===== MODAL BOX ===== */
.modal-box {
    background: white;
    border-radius: var(--radius);
    padding: 24px 28px;
    max-width: 420px;
    width: 90%;
    box-shadow: var(--shadow-lg);
    animation: slideUp 0.25s ease;
    position: relative;
}
@keyframes slideUp {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

/* ===== MODAL HEADER ===== */
.modal-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 16px;
    padding-bottom: 14px;
    border-bottom: 1px solid var(--border);
}
.modal-header.promote { color: var(--success); }
.modal-header.undo { color: var(--warning); }
.modal-header i {
    font-size: 1.3rem;
    background: var(--light);
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
}
.modal-header h3 {
    font-size: 1.15rem;
    font-weight: 600;
    color: var(--dark);
    margin: 0;
}

/* ===== MODAL BODY ===== */
.modal-body {
    color: var(--text);
    font-size: 0.95rem;
    line-height: 1.6;
    margin-bottom: 20px;
}
.modal-body .count-highlight {
    background: var(--light);
    padding: 10px 14px;
    border-radius: var(--radius-sm);
    margin: 12px 0;
    font-weight: 600;
    color: var(--dark);
}
.modal-body .count-highlight span {
    color: var(--primary);
    font-size: 1.1rem;
}
.modal-body .student-name {
    background: var(--light);
    padding: 10px 14px;
    border-radius: var(--radius-sm);
    margin: 12px 0;
    font-weight: 600;
    color: var(--dark);
    text-align: center;
}
.modal-body .warning-text {
    color: var(--warning-dark);
    font-size: 0.9rem;
    margin-top: 8px;
}

/* ===== MODAL FOOTER ===== */
.modal-footer {
    display: flex;
    gap: 12px;
    justify-content: flex-end;
}
.modal-btn {
    padding: 10px 22px;
    border-radius: var(--radius-sm);
    font-size: 0.95rem;
    font-weight: 600;
    cursor: pointer;
    transition: var(--transition);
    border: none;
}
.modal-btn.cancel {
    background: var(--light);
    color: var(--text);
}
.modal-btn.cancel:hover {
    background: var(--border);
    transform: translateY(-1px);
}
.modal-btn.confirm {
    background: linear-gradient(135deg, var(--success), var(--success-dark));
    color: white;
}
.modal-btn.confirm:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(34, 197, 94, 0.3);
}
.modal-btn.undo-confirm {
    background: linear-gradient(135deg, var(--warning), var(--warning-dark));
    color: white;
}
.modal-btn.undo-confirm:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
}

/* ===== MODAL CLOSE BUTTON ===== */
.modal-close {
    position: absolute;
    top: 12px;
    right: 12px;
    background: none;
    border: none;
    font-size: 1.4rem;
    color: var(--text-light);
    cursor: pointer;
    padding: 4px;
    border-radius: 6px;
    transition: var(--transition);
    line-height: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
}
.modal-close:hover {
    color: var(--danger);
    background: #fee2e2;
}

/* ===== RESPONSIVE: DESKTOP (≥993px) ===== */
@media (min-width: 993px) {
    body.sidebar-active .container { margin-left: var(--sidebar-width); }
}

/* ===== RESPONSIVE: TABLET & MOBILE (≤992px) ===== */
@media (max-width: 992px) {
    html, body, .container, .table-wrapper { overflow-x: hidden !important; max-width: 100vw !important; }
    .container { margin-left: 0 !important; padding: 15px !important; }
    
    .page-header { padding: 15px !important; flex-direction: column; align-items: flex-start !important; }
    .page-header h2 { font-size: 1.2rem !important; }
    
    .section-header { padding: 12px 15px !important; flex-direction: column; align-items: stretch !important; }
    .search-box { max-width: 100% !important; }
    .filter-select { width: 100%; min-width: auto; }
    
    .action-bar { flex-direction: column; align-items: stretch !important; padding: 12px 15px !important; }
    .action-bar label { justify-content: center; }
    
    .comp-section-title { padding: 12px 16px !important; font-size: 1rem !important; }
    
    table { min-width: 100% !important; font-size: 0.88rem !important; }
    th, td { padding: 11px 12px !important; font-size: 0.85rem !important; }
    
    .grade-badge, .status-badge, .award-badge {
        padding: 4px 10px !important;
        font-size: 0.8rem !important;
        min-width: auto !important;
    }
    
    .btn-promote, .btn-back, .btn-filter, .btn-clear { width: 100%; justify-content: center; }
    
    .modal-box { padding: 20px 24px !important; width: 95% !important; }
    .modal-footer { flex-direction: column; }
    .modal-btn { width: 100%; }
}

/* ===== RESPONSIVE: SMALL MOBILE (≤768px) ===== */
@media (max-width: 768px) {
    .container { padding: 12px !important; }
    
    /* Convert table to card layout */
    .table-wrapper { overflow: visible !important; }
    table { display: block !important; min-width: auto !important; }
    thead { display: none !important; }
    tbody { display: flex !important; flex-direction: column !important; gap: 12px !important; }
    
    tr {
        display: flex !important;
        flex-direction: column !important;
        background: white !important;
        border: 1px solid var(--border) !important;
        border-radius: var(--radius) !important;
        padding: 0 !important;
        margin: 0 !important;
        box-shadow: var(--shadow) !important;
    }
    
    td {
        display: flex !important;
        justify-content: space-between !important;
        align-items: center !important;
        padding: 10px 14px !important;
        border-bottom: 1px solid var(--border) !important;
        font-size: 0.85rem !important;
        min-height: 42px !important;
    }
    td:last-child { border-bottom: none !important; }
    
    /* Label mapping for mobile cards */
    td:nth-child(1)::before { content: "Select"; font-weight: 600; color: var(--dark); }
    td:nth-child(2)::before { content: "Student"; font-weight: 600; color: var(--dark); }
    td:nth-child(3)::before { content: "Username"; font-weight: 600; color: var(--dark); }
    td:nth-child(4)::before { content: "Club"; font-weight: 600; color: var(--dark); }
    td:nth-child(5)::before { content: "Talent"; font-weight: 600; color: var(--dark); }
    td:nth-child(6)::before { content: "Score"; font-weight: 600; color: var(--dark); }
    td:nth-child(7)::before { content: "Grade"; font-weight: 600; color: var(--dark); }
    td:nth-child(8)::before { content: "Status"; font-weight: 600; color: var(--dark); }
    td:nth-child(9)::before { content: "Awards"; font-weight: 600; color: var(--dark); }
    td:nth-child(10)::before { content: "Undo"; font-weight: 600; color: var(--dark); }
    
    td::before {
        flex: 0 0 40% !important;
        text-align: left !important;
        font-size: 0.8rem !important;
        margin-right: 10px !important;
    }
    
    td > * {
        flex: 1 !important;
        text-align: right !important;
        display: flex !important;
        justify-content: flex-end !important;
        align-items: center !important;
    }
    
    .grade-badge, .status-badge, .award-badge {
        justify-content: flex-end !important;
        margin-left: auto !important;
    }
    
    .empty-state { padding: 35px 15px !important; }
    .empty-state i { font-size: 2.5rem !important; }
}

/* ===== RESPONSIVE: EXTRA SMALL (≤480px) ===== */
@media (max-width: 480px) {
    .container { padding: 10px !important; }
    td { padding: 9px 12px !important; font-size: 0.8rem !important; min-height: 40px !important; }
    td::before { flex: 0 0 42% !important; font-size: 0.75rem !important; }
    td > * { font-size: 0.8rem !important; }
    
    .comp-section-title { font-size: 0.95rem !important; padding: 10px 14px !important; }
    .comp-badge { font-size: 0.8rem !important; padding: 3px 10px !important; }
    
    .modal-box { padding: 18px 20px !important; }
    .modal-header h3 { font-size: 1.1rem !important; }
}

/* ===== ACCESSIBILITY: REDUCED MOTION ===== */
@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
        scroll-behavior: auto !important;
    }
    tbody tr:hover, .btn-promote:hover, .btn-undo:hover, .modal-btn:hover {
        transform: none !important;
    }
}

/* ===== ACCESSIBILITY: HIGH CONTRAST ===== */
@media (prefers-contrast: high) {
    :root {
        --border: #000;
        --text: #000;
        --text-light: #333;
    }
    .table-wrapper, .page-header, .empty-state, .modal-box, tr {
        border: 2px solid #000 !important;
    }
    .grade-badge, .status-badge, .award-badge {
        border: 2px solid currentColor !important;
    }
    .btn-promote, .btn-back, .modal-btn {
        border: 2px solid currentColor !important;
    }
}

/* ===== PRINT STYLES ===== */
@media print {
    .sidebar, .navbar, .menu-toggle, .sidebar-overlay,
    .action-bar, .btn-promote, .btn-undo, .modal-overlay,
    .filter-select, .btn-filter, .btn-clear {
        display: none !important;
    }
    body {
        padding-top: 0;
        background: white;
        color: #000;
        overflow-x: visible !important;
    }
    .container { max-width: 100%; padding: 0; margin: 0 !important; }
    .page-header, .comp-section-title {
        background: none !important;
        box-shadow: none !important;
        border: 1px solid #ccc !important;
        color: #000 !important;
    }
    table {
        display: table !important;
        box-shadow: none;
        border: 1px solid #ccc;
        min-width: auto !important;
    }
    thead { display: table-header-group !important; position: static !important; }
    tbody { display: table-row-group !important; }
    tr { display: table-row !important; border: none !important; }
    th, td {
        display: table-cell !important;
        border: 1px solid #ccc;
        padding: 6px;
        font-size: 0.8rem;
        white-space: normal !important;
        position: static !important;
        text-align: left !important;
    }
    td::before { display: none !important; }
    .grade-badge, .status-badge, .award-badge {
        border: 1px solid #000;
        color: #000 !important;
        background: none !important;
        padding: 3px 8px;
    }
}
    </style>
</head>
<body>
<?php include 'district_manager_header.php'; ?>
<div class="container">
    <div class="page-header">
        <div><h2><i class="fas fa-clipboard-list"></i> <?= htmlspecialchars($school_info['school_name'] ?? 'Select a School') ?></h2></div>
    </div>

    <?php if($promo_success): ?><div class="alert-msg alert-success"><i class="fas fa-check-circle"></i> <?= $promo_success ?></div><?php endif; ?>
    <?php if($promo_error): ?><div class="alert-msg alert-error"><i class="fas fa-exclamation-circle"></i> <?= $promo_error ?></div><?php endif; ?>
    <?php if($undo_success): ?><div class="alert-msg alert-success"><i class="fas fa-undo"></i> <?= $undo_success ?></div><?php endif; ?>
    <?php if($undo_error): ?><div class="alert-msg alert-error"><i class="fas fa-exclamation-circle"></i> <?= $undo_error ?></div><?php endif; ?>

    <?php if($school_info): ?>
        <form method="GET" style="margin-bottom:15px;" id="searchForm">
            <input type="hidden" name="school_id" value="<?= htmlspecialchars($school_id) ?>">
            <div class="section-header">
                <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;width:100%;">
                    <!-- Search Box -->
                    <div class="search-box" style="flex:1;min-width:180px;">
                        <i class="fas fa-search" style="margin-right:6px;color:var(--text-light);"></i>
                        <input type="text" name="results_search" id="liveSearch" placeholder="Search by name or username..." value="<?= htmlspecialchars($_GET['results_search'] ?? '') ?>" autocomplete="off">
                        <i class="fas fa-spinner fa-spin loading" id="searchLoading"></i>
                    </div>
                    
                    <!-- Competition Filter -->
                    <select name="filter_comp" class="filter-select" id="compFilter">
                        <option value="0">All Competitions</option>
                        <?php for($c = 1; $c <= 4; $c++): ?>
                            <option value="<?= $c ?>" <?= $selected_comp == $c ? 'selected' : '' ?>>
                                Competition <?= $c ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                    
                    <!-- Year Filter -->
                    <select name="filter_year" class="filter-select" id="yearFilter">
                        <?php foreach($available_years as $year): ?>
                            <option value="<?= $year ?>" <?= $selected_year == $year ? 'selected' : '' ?>>
                                <?= $year ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <!-- Filter Buttons -->
                    <button type="submit" class="btn-filter">
                        <i class="fas fa-filter"></i> Filter
                    </button>
                    <?php if(!empty($_GET['results_search']) || $selected_comp != 0 || $selected_year != date('Y')): ?>
                        <a href="?school_id=<?= htmlspecialchars($school_id) ?>" class="btn-clear">
                            <i class="fas fa-times"></i> Clear
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>

        <?php if(!empty($competitions_data) || !empty($_GET['results_search'])): ?>
            <form method="POST" id="promoteForm">
                <input type="hidden" name="action" value="promote">
                <input type="hidden" name="school_id" value="<?= htmlspecialchars($school_id) ?>">
                
                <!-- Global Action Bar -->
                <div class="action-bar">
                    <label style="display:flex;align-items:center;gap:5px;font-weight:500;cursor:pointer;font-size:0.9rem;">
                        <input type="checkbox" id="selectAllPending"> Select All Pending
                    </label>
                    <button type="button" class="btn-promote" id="promoteBtn" disabled>
                        <i class="fas fa-check-circle"></i> Promote Selected (<span id="selCount">0</span>)
                    </button>
                </div>

                <!-- Loop through competitions -->
                <?php foreach($competitions_data as $comp_num => $results): ?>
                    <div class="comp-section-title">
                        <i class="fas fa-trophy"></i> Competition <?= (int)$comp_num ?> (<?= $selected_year ?>)
                        <span class="comp-badge"><?= count($results) ?> Results</span>
                    </div>
                    
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th style="width:35px;text-align:center;"><input type="checkbox" class="select-all-comp" data-comp="<?= $comp_num ?>"></th>
                                    <th>Student</th>
                                    <th>Username</th>
                                    <th>Club</th>
                                    <th>Talent</th>
                                    <th>Score</th>
                                    <th>Grade</th>
                                    <th>Status</th>
                                    <th>Awards</th>
                                    <th style="width:50px;text-align:center;">Undo</th>
                                </tr>
                            </thead>
                            <tbody id="resultsBody_<?= $comp_num ?>">
                                <?php foreach($results as $r): 
                                    $isPending = ($r['status'] === 'Pending');
                                    $isPromoted = ($r['status'] === 'Promoted');
                                    $gradeClass = match(strtolower($r['grade'][0] ?? '')){'a'=>'grade-a','b'=>'grade-b','c'=>'grade-c','d'=>'grade-d',default=>'grade-f'};
                                    $statusClass = match($r['status']){'Pending'=>'status-pending','Promoted'=>'status-promoted',default=>'status-not-pending'};
                                    $isAwarded = ($r['total_score'] >= 50);
                                    $awardText = $isAwarded ? '🏆 Awarded' : '🎖️ Not Awarded';
                                    $awardClass = $isAwarded ? 'award-yes' : 'award-no';
                                ?>
                                <tr>
                                    <td style="text-align:center;">
                                        <?php if($isPending): ?>
                                            <input type="checkbox" name="promote_ids[]" value="<?= $r['result_id'] ?>" class="promote-check">
                                        <?php else: ?>
                                            <span style="color:#cbd5e1;">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?= htmlspecialchars($r['student_name']) ?></strong></td>
                                    <td style="font-family:monospace;color:#2563eb;word-break:break-all"><?= htmlspecialchars($r['username']) ?></td>
                                    <td><?= htmlspecialchars($r['club']) ?></td>
                                    <td><?= htmlspecialchars($r['talent_name']) ?></td>
                                    <td><strong><?= $r['total_score'] ?>%</strong></td>
                                    <td><span class="grade-badge <?= $gradeClass ?>"><?= htmlspecialchars($r['grade']) ?></span></td>
                                    <td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($r['status']) ?></span></td>
                                    <td><span class="award-badge <?= $awardClass ?>"><?= $awardText ?></span></td>
                                    <td style="text-align:center;">
                                        <?php if($isPromoted): ?>
                                            <button type="button" class="btn-undo" 
                                                    data-result-id="<?= (int)$r['result_id'] ?>" 
                                                    data-student="<?= htmlspecialchars($r['student_name'], ENT_QUOTES) ?>"
                                                    title="Undo promotion">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                        <?php else: ?>
                                            <span style="color:#cbd5e1;">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endforeach; ?>
                
                <!-- No Results Message for Search -->
                <div id="noResults" class="no-results" style="display:none;">
                    <i class="fas fa-search"></i><br><br>
                    No students match "<?= htmlspecialchars($_GET['results_search'] ?? '') ?>"
                </div>
                
            </form>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-clipboard-list"></i><br><br>
                <strong>No results found</strong><br>
                <?php if(!empty($_GET['results_search']) || !empty($_GET['date_from']) || $selected_comp != 0): ?>
                    Try adjusting filters, or <a href="?school_id=<?= htmlspecialchars($school_id) ?>" style="color:var(--primary);">clear all</a>.
                <?php else: ?>
                    No assessments uploaded yet for <?= $selected_year ?>.
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-exclamation-triangle"></i><br><br>
            <strong>Invalid School</strong><br>
        </div>
    <?php endif; ?>
</div>

<!-- PROMOTION MODAL -->
<div class="modal-overlay" id="promoteModal" role="dialog" aria-modal="true" aria-hidden="true">
    <div class="modal-box">
        <button class="modal-close" id="promoteModalClose" aria-label="Close">&times;</button>
        <div class="modal-header promote"><i class="fas fa-check-circle"></i><h3>Confirm Promotion</h3></div>
        <div class="modal-body">
            <p>Are you sure you want to promote the selected students?</p>
            <div class="count-highlight"><span id="modalPromoteCount">0</span> student(s) will be marked as "Promoted"</div>
            <p class="warning-text">⚠️ This action cannot be undone.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="modal-btn cancel" id="promoteModalCancel">Cancel</button>
            <button type="button" class="modal-btn confirm" id="promoteModalConfirm">Yes, Promote</button>
        </div>
    </div>
</div>

<!-- UNDO MODAL -->
<div class="modal-overlay" id="undoModal" role="dialog" aria-modal="true" aria-hidden="true">
    <div class="modal-box">
        <button class="modal-close" id="undoModalClose" aria-label="Close">&times;</button>
        <div class="modal-header undo"><i class="fas fa-undo"></i><h3>Revert Promotion</h3></div>
        <div class="modal-body">
            <p>Revert this student's status back to "Pending"?</p>
            <div class="student-name" id="undoStudentName">Student Name</div>
            <p class="warning-text">⚠️ The student will need to be promoted again if needed.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="modal-btn cancel" id="undoModalCancel">Cancel</button>
            <button type="button" class="modal-btn undo-confirm" id="undoModalConfirm">Yes, Revert</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const promoteForm = document.getElementById('promoteForm');
    const promoteBtn = document.getElementById('promoteBtn');
    const selCount = document.getElementById('selCount');
    const checkboxes = document.querySelectorAll('.promote-check');
    const selectAllMain = document.getElementById('selectAllPending');
    const liveSearch = document.getElementById('liveSearch');
    const searchLoading = document.getElementById('searchLoading');
    const noResults = document.getElementById('noResults');
    const schoolId = document.querySelector('input[name="school_id"]').value;
    const promoteModal = document.getElementById('promoteModal');
    const promoteModalClose = document.getElementById('promoteModalClose');
    const promoteModalCancel = document.getElementById('promoteModalCancel');
    const promoteModalConfirm = document.getElementById('promoteModalConfirm');
    const modalPromoteCount = document.getElementById('modalPromoteCount');
    const undoModal = document.getElementById('undoModal');
    const undoModalClose = document.getElementById('undoModalClose');
    const undoModalCancel = document.getElementById('undoModalCancel');
    const undoModalConfirm = document.getElementById('undoModalConfirm');
    const undoStudentName = document.getElementById('undoStudentName');
    const compFilter = document.getElementById('compFilter');
    const yearFilter = document.getElementById('yearFilter');
    
    function updateCount() {
        const checked = document.querySelectorAll('.promote-check:checked').length;
        selCount.textContent = checked;
        promoteBtn.disabled = (checked === 0);
    }
    
    // Event listeners for individual checkboxes
    document.querySelectorAll('.promote-check').forEach(cb => cb.addEventListener('change', updateCount));
    
    // Select All Pending Button Logic
    if(selectAllMain) {
        selectAllMain.addEventListener('change', function(e) {
            document.querySelectorAll('.promote-check').forEach(cb => cb.checked = e.target.checked);
            updateCount();
        });
    }
    
    // Per-competition Select All
    document.querySelectorAll('.select-all-comp').forEach(cb => {
        cb.addEventListener('change', function(e) {
            const comp = this.dataset.comp;
            const tbody = document.getElementById('resultsBody_' + comp);
            if(tbody) {
                tbody.querySelectorAll('.promote-check').forEach(cb => cb.checked = e.target.checked);
            }
            updateCount();
        });
    });
    
    if(promoteBtn && promoteModal) {
        promoteBtn.addEventListener('click', function(e) {
            e.preventDefault();
            const checked = document.querySelectorAll('.promote-check:checked').length;
            if(checked === 0) { alert('⚠️ Please select at least one pending student.'); return; }
            modalPromoteCount.textContent = checked;
            promoteModal.classList.add('active');
            promoteModal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        });
    }
    
    function closePromoteModal() {
        promoteModal.classList.remove('active');
        promoteModal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }
    if(promoteModalClose) promoteModalClose.addEventListener('click', closePromoteModal);
    if(promoteModalCancel) promoteModalCancel.addEventListener('click', closePromoteModal);
    if(promoteModal) promoteModal.addEventListener('click', function(e) { if(e.target === promoteModal) closePromoteModal(); });
    document.addEventListener('keydown', function(e) { if(e.key === 'Escape' && promoteModal.classList.contains('active')) closePromoteModal(); });
    if(promoteModalConfirm && promoteForm) promoteModalConfirm.addEventListener('click', function() { closePromoteModal(); promoteForm.submit(); });
    
    let undoResultId = null;
    let undoSchoolId = schoolId;
    
    // Delegate event listener for Undo buttons
    document.body.addEventListener('click', function(e) {
        if(e.target.closest('.btn-undo')) {
            const btn = e.target.closest('.btn-undo');
            undoResultId = btn.getAttribute('data-result-id');
            const studentName = btn.getAttribute('data-student');
            undoStudentName.textContent = studentName;
            undoModal.classList.add('active');
            undoModal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        }
    });
    
    function closeUndoModal() {
        undoModal.classList.remove('active');
        undoModal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        undoResultId = null;
    }
    if(undoModalClose) undoModalClose.addEventListener('click', closeUndoModal);
    if(undoModalCancel) undoModalCancel.addEventListener('click', closeUndoModal);
    if(undoModal) undoModal.addEventListener('click', function(e) { if(e.target === undoModal) closeUndoModal(); });
    document.addEventListener('keydown', function(e) { if(e.key === 'Escape' && undoModal.classList.contains('active')) closeUndoModal(); });
    
    if(undoModalConfirm) {
        undoModalConfirm.addEventListener('click', function() {
            if(undoResultId) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = window.location.href.split('?')[0];
                const actionInput = document.createElement('input');
                actionInput.type = 'hidden'; actionInput.name = 'action'; actionInput.value = 'undo_promote';
                const resultInput = document.createElement('input');
                resultInput.type = 'hidden'; resultInput.name = 'result_id'; resultInput.value = undoResultId;
                const schoolInput = document.createElement('input');
                schoolInput.type = 'hidden'; schoolInput.name = 'school_id'; schoolInput.value = undoSchoolId;
                form.appendChild(actionInput); form.appendChild(resultInput); form.appendChild(schoolInput);
                document.body.appendChild(form); form.submit();
            }
            closeUndoModal();
        });
    }
    
    let searchTimeout;
    if(liveSearch) {
        liveSearch.addEventListener('input', function(e) {
            const query = e.target.value.trim();
            clearTimeout(searchTimeout);
            searchLoading.classList.add('active');
            searchTimeout = setTimeout(function() {
                if (query === '') {
                    // Reload with current filters
                    const currentUrl = new URL(window.location);
                    window.location.href = currentUrl.href;
                    return;
                }
                let ajaxUrl = '?ajax_search=1&school_id=' + encodeURIComponent(schoolId);
                if (query) ajaxUrl += '&q=' + encodeURIComponent(query);
                if (compFilter && compFilter.value) ajaxUrl += '&filter_comp=' + encodeURIComponent(compFilter.value);
                if (yearFilter && yearFilter.value) ajaxUrl += '&filter_year=' + encodeURIComponent(yearFilter.value);
                
                fetch(ajaxUrl).then(response => response.json()).then(data => {
                    searchLoading.classList.remove('active');
                    if (data.success) { 
                        updateResultsTableFlat(data.data); 
                        updateCheckboxes(); 
                        updateCount(); 
                    }
                }).catch(error => { console.error('🔍 Search error:', error); searchLoading.classList.remove('active'); });
            }, 300);
        });
    }
    
    // Function to render flat list from AJAX
    function updateResultsTableFlat(results) {
        document.querySelectorAll('.comp-section-title').forEach(el => el.style.display = 'none');
        document.querySelectorAll('.table-wrapper').forEach(el => el.style.display = 'none');
        
        if (results.length === 0) { 
            noResults.style.display = 'block'; 
            return; 
        }
        
        noResults.style.display = 'none';
        
        let searchContainer = document.getElementById('searchResultsContainer');
        if(!searchContainer) {
            searchContainer = document.createElement('div');
            searchContainer.id = 'searchResultsContainer';
            document.getElementById('promoteForm').appendChild(searchContainer);
        }
        searchContainer.style.display = 'block';
        
        let html = `<div class="comp-section-title"><i class="fas fa-search"></i> Search Results (${results.length})</div>`;
        html += `<div class="table-wrapper"><table><thead><tr>
            <th style="width:35px;text-align:center;"><input type="checkbox" id="selectAllSearch"></th>
            <th>Student</th><th>Username</th><th>Club</th><th>Talent</th><th>Score</th><th>Grade</th><th>Status</th><th>Awards</th><th style="width:50px;text-align:center;">Undo</th>
        </tr></thead><tbody>`;
        
        results.forEach(r => {
            html += `<tr>
                <td style="text-align:center;">${r.checkbox_html}</td>
                <td><strong>${r.student_name}</strong></td>
                <td style="font-family:monospace;color:#2563eb;word-break:break-all">${r.username}</td>
                <td>${r.club}</td>
                <td>${r.talent_name}</td>
                <td><strong>${r.total_score}%</strong></td>
                <td><span class="grade-badge ${r.grade_class}">${r.grade}</span></td>
                <td><span class="status-badge ${r.status_class}">${r.status}</span></td>
                <td>${r.award_html}</td>
                <td style="text-align:center;">${r.undo_btn_html}</td>
            </tr>`;
        });
        html += `</tbody></table></div>`;
        searchContainer.innerHTML = html;
        
        const selectAllSearch = document.getElementById('selectAllSearch');
        if(selectAllSearch) {
            selectAllSearch.addEventListener('change', function(e) {
                searchContainer.querySelectorAll('.promote-check').forEach(cb => cb.checked = e.target.checked);
                updateCount();
            });
        }
    }
    
    function updateCheckboxes() { document.querySelectorAll('.promote-check').forEach(cb => cb.addEventListener('change', updateCount)); }
    
    // Auto-submit filter form when dropdowns change
    if(compFilter) compFilter.addEventListener('change', function() { document.getElementById('searchForm').submit(); });
    if(yearFilter) yearFilter.addEventListener('change', function() { document.getElementById('searchForm').submit(); });
    
    updateCount();
});
</script>
</body>
</html>