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

// ✅ SECURITY FIX: Standardized authentication check
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'district_manager') {
    header("Location: /talent_in_school/login/unified_login.php?role=district_manager");
    exit;
}

// 🔐 SECURITY FIX: Use standardized session keys
$dm_region   = trim(strtolower($_SESSION['region'] ?? ''));
$dm_district = trim(strtolower($_SESSION['district'] ?? ''));
$dm_name     = $_SESSION['user_name'] ?? 'District Manager';

$messages = [];
define('PASS_THRESHOLD', 50);

// 🎯 NEW: Get filter values for competition and year with validation
$selected_year = isset($_GET['filter_year']) ? (int)$_GET['filter_year'] : (int)date('Y');
$selected_comp = isset($_GET['filter_comp']) ? (int)$_GET['filter_comp'] : 0; // 0 = all competitions

// Validate competition filter (1-4 or 0 for all)
if ($selected_comp < 0 || $selected_comp > 4) {
    $selected_comp = 0;
}

// Helper functions
function getStatus($marks) { 
    return ($marks >= PASS_THRESHOLD) ? 'Pending' : 'Not Pending'; 
}
function getGrade($marks) {
    if ($marks >= 90) return 'A+'; 
    elseif ($marks >= 75) return 'A'; 
    elseif ($marks >= 60) return 'B+';
    elseif ($marks >= 50) return 'B'; 
    elseif ($marks >= 40) return 'C'; 
    elseif ($marks >= 30) return 'D';
    elseif ($marks >= 20) return 'E'; 
    else return 'F';
}
function getGradePoint($grade) {
    return match($grade) { 
        'A+' => 1.0, 'A' => 1.5, 'B+' => 2.0, 'B' => 2.5, 
        'C' => 3.0, 'D' => 3.5, 'E' => 4.0, 
        default => 4.5 
    };
}
function getRemark($grade) {
    return match($grade) { 
        'A+' => 'Excellent', 'A' => 'Very Good', 'B+' => 'Good', 
        'B' => 'Satisfactory', 'C' => 'Fair', 'D' => 'Poor', 
        'E' => 'Unsatisfactory', 'F' => 'Failure', 
        default => '' 
    };
}

/* ========================================
   📥 HANDLE FORM SUBMISSION -> district_result TABLE
   ✅ FIXED: Nested array structure results[comp_num][student_id] prevents overwrites
   ✅ Processes ALL results from ALL competitions in one submission
   ✅ Case-insensitive region/district verification
   ======================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_all_results'])) {
    $results = $_POST['results'] ?? []; // Structure: results[comp_num][student_id][data]
    
    if (empty($results)) {
        $messages[] = ["type" => "error", "text" => "⚠️ No student data received for upload."];
    } else {
        $success_count = 0; 
        $error_count = 0; 
        $skipped_count = 0; 
        $validation_errors = [];
        
        // ✅ Loop through each competition number
        foreach ($results as $comp_num => $students_data) {
            $comp_num = (int)$comp_num;
            if ($comp_num < 1 || $comp_num > 4) continue; // Validate competition number
            
            // ✅ Loop through each student in this competition
            foreach ($students_data as $student_id => $data) {
                $marks_raw = $data['marks'] ?? '';
                
                // ✅ Allow empty marks to be skipped gracefully
                if ($marks_raw === '' || $marks_raw === null) { 
                    $skipped_count++; 
                    continue; 
                }
                
                // ✅ FIXED: Accept decimal marks and convert to integer
                $marks_float = filter_var($marks_raw, FILTER_VALIDATE_FLOAT);
                if ($marks_float === false) {
                    $validation_errors[] = "Student #{$student_id} (Comp {$comp_num}): Invalid mark '{$marks_raw}'"; 
                    $error_count++; 
                    continue; 
                }
                
                $marks = (int)round($marks_float);
                if ($marks < 0 || $marks > 100) { 
                    $validation_errors[] = "Student #{$student_id} (Comp {$comp_num}): Mark out of range (0-100)"; 
                    $error_count++; 
                    continue; 
                }
                
                // Get form data
                $talent = trim($data['talent'] ?? ''); 
                $school_id = trim($data['school_id'] ?? '');
                
                // 🔐 Verify school belongs to this manager's region/district (case-insensitive)
                $verifyStmt = $pdo->prepare("SELECT 1 FROM schools WHERE LOWER(TRIM(school_id)) = LOWER(TRIM(?)) AND LOWER(TRIM(region)) = ? AND LOWER(TRIM(district)) = ?");
                $verifyStmt->execute([$school_id, $dm_region, $dm_district]);
                if ($verifyStmt->fetch() === false) { 
                    $validation_errors[] = "School {$school_id} not authorized for your district"; 
                    $error_count++; 
                    continue; 
                }
                
                // Calculate derived values
                $grade = getGrade($marks); 
                $status = getStatus($marks); 
                $grade_point = (float)getGradePoint($grade); 
                $remark_text = getRemark($grade);
                
                try {
                    // Check if result already exists for this student + talent + competition + year
                    $check = $pdo->prepare("SELECT id FROM district_result WHERE student_id = ? AND LOWER(talent_name) = LOWER(?) AND competition_number = ? AND competition_year = ?");
                    $check->execute([(int)$student_id, $talent, $comp_num, $selected_year]); 
                    $exists = $check->fetch();
                    
                    if ($exists) {
                        // UPDATE existing record
                        $stmt = $pdo->prepare("
                            UPDATE district_result 
                            SET total_score = ?, grade = ?, grade_point = ?, status = ?, remarks = ?, uploaded_by = ?, updated_at = NOW() 
                            WHERE student_id = ? AND LOWER(talent_name) = LOWER(?) AND competition_number = ? AND competition_year = ?
                        ");
                        $stmt->execute([$marks, $grade, $grade_point, $status, $remark_text, $dm_name, (int)$student_id, $talent, $comp_num, $selected_year]);
                    } else {
                        // INSERT new record
                        $stmt = $pdo->prepare("
                            INSERT INTO district_result (student_id, talent_name, total_score, grade, grade_point, status, remarks, uploaded_by, competition_number, competition_year, uploaded_at) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                        ");
                        $stmt->execute([(int)$student_id, $talent, $marks, $grade, $grade_point, $status, $remark_text, $dm_name, $comp_num, $selected_year]);
                    }
                    $success_count++;
                    
                } catch (PDOException $e) { 
                    $validation_errors[] = "Student #{$student_id} (Comp {$comp_num}) DB Error: " . htmlspecialchars($e->getMessage()); 
                    $error_count++; 
                }
            }
        }
        
        // Build summary message
        $summary_parts = [];
        if ($success_count > 0) $summary_parts[] = "$success_count result(s) uploaded successfully";
        if ($skipped_count > 0) $summary_parts[] = "$skipped_count skipped (empty fields)";
        if ($error_count > 0) $summary_parts[] = "$error_count failed validation";
        
        if (!empty($summary_parts)) { 
            $msg_type = ($error_count > 0 && $success_count === 0) ? 'error' : 'success'; 
            $messages[] = [
                "type" => $msg_type, 
                "text" => ($msg_type === 'error' ? '⚠️ ' : '✅ ') . implode(", ", $summary_parts) . "!"
            ]; 
        }
        
        if (!empty($validation_errors)) { 
            foreach ($validation_errors as $err) {
                $messages[] = ["type" => "error", "text" => "🐛 " . $err]; 
            }
        }
    }
}

/* ===============================
   📋 FETCH ALL PROMOTED STUDENTS GROUPED BY COMPETITION
   =============================== */
$competitions_data = [];
$available_years = [];

// 🎯 Fetch available years for this district from database
$yearStmt = $pdo->prepare("
    SELECT DISTINCT r.competition_year 
    FROM results r 
    JOIN students s ON r.student_id = s.id 
    JOIN schools sch ON s.school_id = sch.school_id 
    WHERE LOWER(TRIM(sch.region)) = ? AND LOWER(TRIM(sch.district)) = ? AND r.status = 'Promoted'
    ORDER BY r.competition_year DESC
");
$yearStmt->execute([$dm_region, $dm_district]);
$available_years = $yearStmt->fetchAll(PDO::FETCH_COLUMN);

// If no years found, use current year as fallback
if (empty($available_years)) {
    $available_years = [date('Y')];
}

// Validate selected year against available years
if (!in_array($selected_year, $available_years)) {
    $selected_year = $available_years[0];
}

// Fetch unique schools for filter dropdown
$schools_stmt = $pdo->prepare("
    SELECT DISTINCT sch.school_id, sch.school_name 
    FROM schools sch 
    JOIN students s ON sch.school_id = s.school_id 
    JOIN results r ON s.id = r.student_id AND s.talent = r.talent_name 
    WHERE LOWER(TRIM(sch.region)) = ? AND LOWER(TRIM(sch.district)) = ? AND r.status = 'Promoted' AND r.competition_year = ?
    ORDER BY sch.school_name ASC
");
$schools_stmt->execute([$dm_region, $dm_district, $selected_year]); 
$available_schools = $schools_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch unique clubs for filter dropdown
$clubs_stmt = $pdo->prepare("
    SELECT DISTINCT s.club 
    FROM students s 
    JOIN schools sch ON s.school_id = sch.school_id 
    JOIN results r ON s.id = r.student_id AND s.talent = r.talent_name 
    WHERE LOWER(TRIM(sch.region)) = ? AND LOWER(TRIM(sch.district)) = ? AND r.status = 'Promoted' AND r.competition_year = ?
    AND s.club IS NOT NULL AND s.club != '' 
    ORDER BY s.club ASC
");
$clubs_stmt->execute([$dm_region, $dm_district, $selected_year]); 
$available_clubs = $clubs_stmt->fetchAll(PDO::FETCH_COLUMN);

// Fetch unique talents for filter dropdown
$talents_stmt = $pdo->prepare("
    SELECT DISTINCT s.talent 
    FROM students s 
    JOIN schools sch ON s.school_id = sch.school_id 
    JOIN results r ON s.id = r.student_id AND s.talent = r.talent_name 
    WHERE LOWER(TRIM(sch.region)) = ? AND LOWER(TRIM(sch.district)) = ? AND r.status = 'Promoted' AND r.competition_year = ?
    AND s.talent IS NOT NULL AND s.talent != '' 
    ORDER BY s.talent ASC
");
$talents_stmt->execute([$dm_region, $dm_district, $selected_year]); 
$available_talents = $talents_stmt->fetchAll(PDO::FETCH_COLUMN);

// 🎯 Fetch students grouped by competition_number (1-4) with year filter
// Determine which competitions to fetch based on filter
$competitions_to_fetch = ($selected_comp > 0 && $selected_comp <= 4) ? [$selected_comp] : [1, 2, 3, 4];

foreach ($competitions_to_fetch as $comp) {
    $s_query = "
        SELECT s.id, s.student_name, s.username, s.club, s.standard, s.talent, 
               sch.school_id, sch.school_name, 
               r.total_score, r.grade, r.remarks, r.grade_point
        FROM students s 
        JOIN schools sch ON s.school_id = sch.school_id 
        JOIN results r ON s.id = r.student_id AND s.talent = r.talent_name 
        WHERE LOWER(TRIM(sch.region)) = ? AND LOWER(TRIM(sch.district)) = ? AND r.status = 'Promoted' 
        AND r.competition_number = ? AND r.competition_year = ?
    ";
    $s_params = [$dm_region, $dm_district, $comp, $selected_year];

    // Apply filters
    $school_filter = trim($_GET['school_filter'] ?? ''); 
    $club_filter = trim($_GET['club_filter'] ?? ''); 
    $talent_filter = trim($_GET['talent_filter'] ?? ''); 
    $search_r = trim($_GET['results_search'] ?? '');

    if (!empty($school_filter)) { 
        $s_query .= " AND sch.school_id = ?"; 
        $s_params[] = $school_filter; 
    }
    if (!empty($club_filter)) { 
        $s_query .= " AND s.club = ?"; 
        $s_params[] = $club_filter; 
    }
    if (!empty($talent_filter)) { 
        $s_query .= " AND s.talent = ?"; 
        $s_params[] = $talent_filter; 
    }
    if (!empty($search_r)) { 
        $sp = "%$search_r%"; 
        $s_query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR s.talent LIKE ? OR sch.school_name LIKE ?)"; 
        $s_params = array_merge($s_params, [$sp, $sp, $sp, $sp]); 
    }

    $s_query .= " ORDER BY sch.school_name ASC, s.student_name ASC";
    $stmt = $pdo->prepare($s_query); 
    $stmt->execute($s_params); 
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (!empty($results)) {
        $competitions_data[$comp] = $results;
    }
}

$total_students = array_sum(array_map('count', $competitions_data));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>District Results - <?= htmlspecialchars($dm_district) ?></title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        :root { --primary:#3498db; --primary-dark:#2980b9; --success:#166534; --success-light:#22c55e; --warning:#92400e; --warning-light:#f59e0b; --info:#1e40af; --info-light:#3b82f6; --purple:#7e22ce; --danger:#ef4444; --text-dark:#1e293b; --text-medium:#334155; --text-light:#64748b; --text-muted:#94a3b8; --bg-light:#f8fafc; --bg-white:#ffffff; --border:#e2e8f0; --shadow:0 3px 8px rgba(0,0,0,0.1); --shadow-hover:0 8px 25px rgba(0,0,0,0.15); --radius:12px; --transition:all 0.3s ease; --navbar-height:76px; --sidebar-width:280px; }
        * { margin:0; padding:0; box-sizing:border-box; }
        body { font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif; background:var(--bg-light); color:var(--text-dark); line-height:1.6; min-height:100vh; }
        .container { padding:20px; transition:margin-left 0.3s ease; max-width:1600px; margin:0 auto; }
        @media (min-width:993px) { body.sidebar-active .container { margin-left:var(--sidebar-width); } }
        @media (max-width:992px) { .container { margin-left:0 !important; } }
        .page-header { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:15px; margin:calc(var(--navbar-height) + 10px) 0 20px; padding-bottom:15px; border-bottom:1px solid var(--border); }
        .page-header h2 { font-size:1.6rem; font-weight:600; color:var(--text-dark); display:flex; align-items:center; gap:10px; }
        .page-header h2 i { color:var(--primary); }
        .page-header p { color:var(--text-light); font-size:0.95rem; margin-top:4px; }
        .btn-back { display:inline-flex; align-items:center; gap:6px; padding:10px 18px; background:var(--bg-white); color:var(--text-medium); text-decoration:none; border-radius:8px; font-weight:500; border:1px solid var(--border); transition:var(--transition); font-size:0.9rem; }
        .btn-back:hover { background:var(--primary); color:white; border-color:var(--primary); transform:translateY(-2px); }
        .message { padding:14px 20px; border-radius:10px; margin-bottom:16px; font-weight:500; display:flex; align-items:center; gap:10px; animation:slideDown 0.3s ease; }
        @keyframes slideDown { from { opacity:0; transform:translateY(-10px); } to { opacity:1; transform:translateY(0); } }
        .message.success { background:#dcfce7; color:var(--success); border:1px solid #86efac; }
        .message.error { background:#fee2e2; color:var(--danger); border:1px solid #fca5a5; }
        .upload-section { display:flex; gap:12px; margin:20px 0; flex-wrap:wrap; }
        .btn-view, .btn-upload { display:inline-flex; align-items:center; gap:8px; padding:12px 22px; border-radius:10px; font-size:0.95rem; font-weight:600; text-decoration:none; border:none; cursor:pointer; transition:var(--transition); }
        .btn-view { background:var(--bg-white); color:var(--text-medium); border:1px solid var(--border); }
        .btn-view:hover { background:var(--primary); color:white; border-color:var(--primary); transform:translateY(-2px); }
        .btn-upload { background:linear-gradient(135deg, var(--success), var(--success-light)); color:white; }
        .btn-upload:hover { transform:translateY(-2px); box-shadow:0 6px 20px rgba(22,101,52,0.4); }
        .filters-bar { background:var(--bg-white); border-radius:var(--radius); padding:16px 20px; margin-bottom:16px; box-shadow:var(--shadow); border:1px solid var(--border); }
        .filters-row { display:flex; align-items:center; gap:12px; flex-wrap:wrap; }
        .search-box { display:flex; align-items:center; background:var(--bg-light); border:2px solid var(--border); border-radius:10px; padding:8px 14px; transition:var(--transition); min-width:220px; flex:1; }
        .search-box:focus-within { border-color:var(--primary); box-shadow:0 0 0 3px rgba(52,152,219,0.15); }
        .search-box i { color:var(--text-light); margin-right:8px; }
        .search-box input { border:none; outline:none; background:transparent; font-size:0.95rem; width:100%; color:var(--text-dark); padding:4px 0; }
        .search-box input::placeholder { color:var(--text-light); }
        .search-box .loading { display:none; color:var(--primary); margin-left:8px; animation:spin 1s linear infinite; }
        .search-box .loading.active { display:inline-block; }
        @keyframes spin { 100% { transform:rotate(360deg); } }
        
        /* 🎯 NEW: Filter Select Styles */
        .filter-select {
            padding: 10px 35px 10px 14px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--bg-white);
            color: var(--text-dark);
            font-size: 0.9rem;
            cursor: pointer;
            transition: var(--transition);
            min-width: 130px;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 16px;
        }
        .filter-select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.15);
        }
        
        .btn-filter { padding:10px 18px; background:var(--primary); color:white; border:none; border-radius:8px; font-weight:500; cursor:pointer; transition:var(--transition); display:inline-flex; align-items:center; gap:6px; }
        .btn-filter:hover { background:var(--primary-dark); transform:translateY(-2px); }
        .btn-clear { padding:10px 18px; background:var(--bg-light); color:var(--text-medium); border:1px solid var(--border); border-radius:8px; font-weight:500; text-decoration:none; transition:var(--transition); display:inline-flex; align-items:center; gap:6px; }
        .btn-clear:hover { background:#e2e8f0; color:var(--danger); border-color:var(--danger); }
        .legend-row { display:flex; gap:20px; margin:16px 0; flex-wrap:wrap; font-size:0.9rem; }
        .legend-item { display:flex; align-items:center; gap:6px; color:var(--text-medium); }
        .legend-dot { width:12px; height:12px; border-radius:50%; display:inline-block; }
        .legend-dot.dot-not-pending { background:#fee2e2; border:2px solid #fca5a5; }
        .legend-dot.dot-pending { background:#fef3c7; border:2px solid #fcd34d; }
        .legend-dot.dot-promoted { background:#dcfce7; border:2px solid #86efac; }
        .table-container { background:var(--bg-white); border-radius:var(--radius); box-shadow:var(--shadow); border:1px solid var(--border); overflow:hidden; position:relative; margin-bottom:30px; }
        .table-wrapper { overflow-x:auto; }
        table { width:100%; border-collapse:collapse; font-size:0.9rem; min-width:900px; }
        thead { background:linear-gradient(135deg, #f1f5f9, #e2e8f0); position:sticky; top:0; z-index:10; }
        th { padding:14px 12px; text-align:left; font-weight:600; color:var(--text-medium); border-bottom:2px solid var(--border); text-transform:uppercase; font-size:0.75rem; letter-spacing:0.5px; white-space:nowrap; }
        td { padding:12px 10px; border-bottom:1px solid var(--border); color:var(--text-medium); vertical-align:middle; }
        tbody tr { transition:var(--transition); }
        tbody tr:hover { background:#f8fafc; }
        tbody tr:last-child td { border-bottom:none; }
        tbody tr.filtered { display:none; }
        tbody tr.highlight-match { background:#fffbeb !important; animation:pulse 0.3s ease; }
        @keyframes pulse { 0% { background:#fffbeb; } 50% { background:#fef3c7; } 100% { background:#fffbeb; } }
        .search-match { background:linear-gradient(120deg, #fef3c7 0%, #fcd34d 50%, #fef3c7 100%); padding:2px 4px; border-radius:4px; font-weight:600; }
        .school-cell { font-weight:500; color:var(--text-dark); white-space:nowrap; }
        .student-name { font-weight:600; color:var(--text-dark); }
        .username-cell { font-family:monospace; color:var(--info); font-size:0.85rem; }
        .club-cell, .talent-cell { font-weight:500; }
        .marks-input { width:85px; padding:8px 12px; border:2px solid var(--border); border-radius:8px; font-size:0.95rem; text-align:center; transition:var(--transition); font-weight:500; }
        .marks-input:focus { outline:none; border-color:var(--primary); box-shadow:0 0 0 3px rgba(52,152,219,0.15); }
        .marks-input.pass { border-color:#86efac; background:#dcfce7; color:var(--success); }
        .marks-input.fail { border-color:#fca5a5; background:#fee2e2; color:var(--danger); }
        .marks-input.invalid { border-color:var(--danger); background:#fef2f2; animation:shake 0.3s ease; }
        @keyframes shake { 0%,100% { transform:translateX(0); } 25% { transform:translateX(-4px); } 75% { transform:translateX(4px); } }
        .grade-badge { display:inline-flex; align-items:center; justify-content:center; padding:5px 14px; border-radius:20px; font-size:0.85rem; font-weight:700; text-transform:uppercase; min-width:45px; }
        .grade-badge.grade-a { background:#dcfce7; color:var(--success); border:1px solid #86efac; }
        .grade-badge.grade-b { background:#fef3c7; color:var(--warning); border:1px solid #fcd34d; }
        .grade-badge.grade-c { background:#dbeafe; color:var(--info); border:1px solid #93c5fd; }
        .grade-badge.grade-d { background:#fee2e2; color:var(--danger); border:1px solid #fca5a5; }
        .grade-badge.grade-f { background:#f1f5f9; color:var(--text-light); border:1px solid #cbd5e1; }
        .grade-point { display:block; font-size:0.7rem; font-weight:500; opacity:0.8; margin-top:2px; }
        .remark-cell { font-weight:500; color:var(--text-medium); }
        .remark-empty { color:var(--text-muted); font-style:italic; }
        .status-badge { display:inline-flex; align-items:center; gap:6px; padding:5px 12px; border-radius:20px; font-size:0.8rem; font-weight:600; }
        .status-badge.status-pending { background:#fef3c7; color:var(--warning); border:1px solid #fcd34d; }
        .status-badge.status-not-pending { background:#fee2e2; color:var(--danger); border:1px solid #fca5a5; }
        .pass-indicator { display:inline-flex; align-items:center; justify-content:center; width:18px; height:18px; border-radius:50%; font-size:0.7rem; font-weight:700; }
        .pass-indicator.pass-yes { background:var(--success); color:white; }
        .pass-indicator.pass-no { background:var(--danger); color:white; }
        .no-results { display:none; text-align:center; padding:50px 20px; color:var(--text-light); }
        .no-results.visible { display:block; }
        .no-results i { font-size:2.5rem; margin-bottom:12px; opacity:0.6; }
        .no-results strong { display:block; margin:8px 0 6px; color:var(--text-medium); }
        .empty-state { text-align:center; padding:60px 20px; color:var(--text-light); background:var(--bg-white); border-radius:var(--radius); border:1px dashed var(--border); }
        .empty-state i { font-size:3rem; margin-bottom:15px; opacity:0.6; }
        .empty-state strong { display:block; margin:10px 0 8px; color:var(--text-medium); font-size:1.1rem; }
        .empty-state p { margin:8px 0; }
        .modal-overlay { display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center; animation:fadeIn 0.2s ease; backdrop-filter:blur(4px); }
        .modal-overlay.active { display:flex; }
        @keyframes fadeIn { from { opacity:0; } to { opacity:1; } }
        .modal-box { background:var(--bg-white); border-radius:16px; padding:24px 28px; max-width:450px; width:90%; box-shadow:0 20px 60px rgba(0,0,0,0.3); animation:slideUp 0.3s ease; position:relative; border:1px solid var(--border); }
        @keyframes slideUp { from { opacity:0; transform:translateY(20px); } to { opacity:1; transform:translateY(0); } }
        .modal-header { display:flex; align-items:center; gap:12px; margin-bottom:16px; padding-bottom:12px; border-bottom:1px solid var(--border); }
        .modal-header i { font-size:1.3rem; color:var(--text-light); background:var(--bg-light); width:36px; height:36px; border-radius:50%; display:flex; align-items:center; justify-content:center; }
        .modal-header h3 { font-size:1.15rem; font-weight:700; color:var(--text-dark); margin:0; }
        .modal-body { color:var(--text-medium); font-size:0.95rem; line-height:1.6; margin-bottom:20px; }
        .summary-stats { background:var(--bg-light); padding:12px 16px; border-radius:8px; margin:12px 0; font-size:0.9rem; }
        .summary-stats .pending { color:var(--warning); font-weight:500; }
        .summary-stats .not-pending { color:var(--danger); font-weight:500; }
        .warning-text { color:var(--warning); font-size:0.85rem; margin-top:8px; }
        .modal-footer { display:flex; gap:12px; justify-content:flex-end; }
        .modal-btn { padding:10px 24px; border-radius:10px; font-size:0.95rem; font-weight:600; cursor:pointer; transition:var(--transition); border:none; }
        .modal-btn.cancel { background:var(--bg-light); color:var(--text-medium); }
        .modal-btn.cancel:hover { background:#e2e8f0; transform:translateY(-1px); }
        .modal-btn.confirm { background:linear-gradient(135deg, var(--success), var(--success-light)); color:white; }
        .modal-btn.confirm:hover { transform:translateY(-1px); box-shadow:0 4px 12px rgba(22,101,52,0.4); }
        .modal-close { position:absolute; top:12px; right:12px; background:none; border:none; font-size:1.3rem; color:var(--text-light); cursor:pointer; padding:4px; border-radius:6px; transition:var(--transition); line-height:1; display:flex; align-items:center; justify-content:center; width:32px; height:32px; }
        .modal-close:hover { color:var(--danger); background:#fee2e2; }
        .notification-toast { position:fixed; bottom:20px; right:20px; padding:14px 20px; border-radius:10px; color:white; font-weight:500; font-size:0.95rem; box-shadow:0 8px 25px rgba(0,0,0,0.2); z-index:10000; animation:slideIn 0.3s ease, fadeOut 0.3s ease 4.7s; max-width:350px; display:flex; align-items:center; gap:10px; transition:opacity 0.3s ease, transform 0.3s ease; }
        .notification-toast.success { background:var(--success); }
        .notification-toast.error { background:var(--danger); }
        @keyframes slideIn { from { transform:translateX(100px); opacity:0; } to { transform:translateX(0); opacity:1; } }
        @keyframes fadeOut { from { opacity:1; } to { opacity:0; } }
        .competition-section { margin-bottom:40px; }
        .competition-header { display:flex; align-items:center; gap:10px; padding:12px 20px; background:linear-gradient(135deg, var(--primary), var(--primary-dark)); color:white; border-radius:var(--radius) var(--radius) 0 0; font-weight:600; font-size:1.1rem; }
        .competition-header i { font-size:1.2rem; }
        .competition-badge { background:rgba(255,255,255,0.2); padding:4px 12px; border-radius:20px; font-size:0.85rem; margin-left:auto; }
        @media (max-width:1024px) { .page-header { flex-direction:column; align-items:flex-start; } .upload-section { width:100%; } }
        @media (max-width:768px) { .container { padding:15px; } .page-header h2 { font-size:1.3rem; } .filters-row { flex-direction:column; align-items:stretch; } .search-box, .filter-select { width:100%; min-width:auto; } .btn-filter, .btn-clear { width:100%; justify-content:center; } th, td { padding:10px 8px; font-size:0.85rem; } th:nth-child(3), td:nth-child(3), th:nth-child(4), td:nth-child(4) { display:none; } .marks-input { width:75px; padding:7px 10px; font-size:0.9rem; } .competition-header { font-size:1rem; padding:10px 15px; } }
        @media (max-width:480px) { .btn-view, .btn-upload { width:100%; justify-content:center; } }
    </style>
</head>
<body>
<?php include 'district_manager_header.php'; ?>
<div class="container">
    <div class="page-header">
        <div>
            <h2><i class="fas fa-clipboard-list"></i> District Results - <?= htmlspecialchars($dm_district) ?></h2>
            <p>Students promoted by sport teachers - Enter district-level results</p>
        </div>
        <a href="district_manager_dashboard.php" class="btn-back"><i class="fas fa-arrow-left"></i> Dashboard</a>
    </div>

    <!-- 📊 MESSAGES -->
    <?php foreach ($messages as $msg): ?>
        <div class="message <?= $msg['type'] ?>">
            <i class="fas <?= $msg['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i> 
            <?= $msg['text'] ?>
        </div>
    <?php endforeach; ?>

    <!-- 🔹 UPLOAD & VIEW BUTTONS -->
    <div class="upload-section">
        <a href="view_district_results.php" class="btn-view"><i class="fas fa-eye"></i> View Uploaded Results</a>
        <button type="button" class="btn-upload" id="uploadBtn"><i class="fas fa-cloud-arrow-up"></i> Upload District Results</button>
    </div>

    <div class="filters-bar">
        <form method="GET" id="searchForm">
            <div class="filters-row">
                <div class="search-box">
                    <i class="fas fa-magnifying-glass"></i>
                    <input type="text" name="results_search" id="liveSearch" placeholder="Search by username or student name..." value="<?= htmlspecialchars($_GET['results_search'] ?? '') ?>" autocomplete="off">
                    <i class="fas fa-spinner fa-spin loading" id="searchLoading"></i>
                </div>
                
                <!-- 🎯 NEW: Competition Filter -->
                <select name="filter_comp" class="filter-select" id="compFilter">
                    <option value="0">All Competitions</option>
                    <?php for($c = 1; $c <= 4; $c++): ?>
                        <option value="<?= $c ?>" <?= $selected_comp == $c ? 'selected' : '' ?>>
                            Competition <?= $c ?>
                        </option>
                    <?php endfor; ?>
                </select>
                
                <!-- 🎯 NEW: Year Filter -->
                <select name="filter_year" class="filter-select" id="yearFilter">
                    <?php foreach($available_years as $year): ?>
                        <option value="<?= $year ?>" <?= $selected_year == $year ? 'selected' : '' ?>>
                            <?= $year ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
               <!-- <select name="school_filter" class="filter-select" id="schoolFilter">
                    <option value="">All Schools</option>
                    <?php foreach($available_schools as $sch): ?>
                        <option value="<?= htmlspecialchars($sch['school_id']) ?>" <?= ($_GET['school_filter'] ?? '') === $sch['school_id'] ? 'selected' : '' ?>><?= htmlspecialchars($sch['school_name']) ?></option>
                    <?php endforeach; ?>
                </select>
              <select name="club_filter" class="filter-select" id="clubFilter">
                    <option value="">All Clubs</option>
                    <?php foreach($available_clubs as $club): ?>
                        <option value="<?= htmlspecialchars($club) ?>" <?= ($_GET['club_filter'] ?? '') === $club ? 'selected' : '' ?>><?= htmlspecialchars($club) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="talent_filter" class="filter-select" id="talentFilter">
                  <option value="">All Talents</option>
                    <?php foreach($available_talents as $tal): ?>
                        <option value="<?= htmlspecialchars($tal) ?>" <?= ($_GET['talent_filter'] ?? '') === $tal ? 'selected' : '' ?>><?= htmlspecialchars($tal) ?></option>
                    <?php endforeach; ?>
                </select>-->
                <button type="submit" class="btn-filter"><i class="fas fa-filter"></i> Filter</button>
                <?php if(!empty($_GET['results_search']) || !empty($_GET['school_filter']) || !empty($_GET['club_filter']) || !empty($_GET['talent_filter']) || $selected_comp != 0 || $selected_year != date('Y')): ?>
                    <a href="?filter_year=<?= $selected_year ?>&filter_comp=<?= $selected_comp ?>" class="btn-clear"><i class="fas fa-xmark"></i> Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="legend-row">
        <div class="legend-item"><span class="legend-dot dot-not-pending"></span> <strong>Not Pending</strong> (<<?= PASS_THRESHOLD ?>%)</div>
        <div class="legend-item"><span class="legend-dot dot-pending"></span> <strong>Pending</strong> (≥<?= PASS_THRESHOLD ?>%)</div>
        <div class="legend-item"><span class="legend-dot dot-promoted"></span> <strong>Promoted</strong> ✓</div>
    </div>

    <?php if (!empty($competitions_data)): ?>
        <!-- ✅ SINGLE FORM WRAPPING ALL COMPETITIONS -->
        <form method="POST" id="bulkUploadForm" action="">
            <input type="hidden" name="submit_all_results" value="1">
            
            <?php foreach ($competitions_data as $comp_num => $students): ?>
                <div class="competition-section">
                    <div class="table-container" id="tableContainer_<?= $comp_num ?>">
                        <div class="competition-header">
                            <i class="fas fa-trophy"></i>
                            Competition <?= $comp_num ?> (<?= $selected_year ?>)
                            <span class="competition-badge"><?= count($students) ?> student<?= count($students) !== 1 ? 's' : '' ?></span>
                        </div>
                        <div class="table-wrapper">
                            <table>
                                <thead>
                                    <tr>
                                        <th>School</th><th>Student</th><th>Username</th><th>Club</th><th>Talent</th>
                                        <th>Marks (0-100%)</th><th>Grade</th><th>Remarks</th><th>Status</th>
                                    </tr>
                                </thead>
                                <tbody id="tableBody_<?= $comp_num ?>">
                                    <?php foreach($students as $student): 
                                        $student_talent = $student['talent']; 
                                        $student_club = $student['club'];
                                        $saved_marks = $student['total_score'] ?? '';
                                        $current_grade = $saved_marks !== '' ? getGrade($saved_marks) : '';
                                        $current_remarks = ($student['remarks'] ?? '') ?: getRemark($current_grade);
                                        $current_grade_point = $student['grade_point'] ?? ($current_grade ? getGradePoint($current_grade) : '');
                                        $gradeClass = $current_grade ? match(strtolower($current_grade[0])){'a'=>'grade-a','b'=>'grade-b','c'=>'grade-c','d'=>'grade-d',default=>'grade-f'} : '';
                                        $inputClass = $saved_marks !== '' ? ($saved_marks >= PASS_THRESHOLD ? 'pass' : 'fail') : '';
                                    ?>
                                    <tr data-username="<?= strtolower(htmlspecialchars($student['username'])) ?>" 
                                        data-school="<?= htmlspecialchars($student['school_name']) ?>" 
                                        data-student-name="<?= strtolower(htmlspecialchars($student['student_name'])) ?>">
                                        <td class="school-cell"><?= htmlspecialchars($student['school_name']) ?></td>
                                        <td><span class="student-name"><?= htmlspecialchars($student['student_name']) ?></span></td>
                                        <td><span class="username-cell"><?= htmlspecialchars($student['username']) ?></span></td>
                                        <td class="club-cell"><?= htmlspecialchars($student_club ?: '—') ?></td>
                                        <td><span class="talent-cell"><?= htmlspecialchars($student_talent ?: '—') ?></span></td>
                                        <td>
                                            <!-- ✅ FIXED: Unique array key prevents overwrites across competitions -->
                                            <input type="number" name="results[<?= $comp_num ?>][<?= $student['id'] ?>][marks]" 
                                                   min="0" max="100" step="0.01" placeholder="0-100" 
                                                   value="<?= htmlspecialchars($saved_marks) ?>" 
                                                   class="marks-input <?= $inputClass ?>" 
                                                   data-student="<?= $student['id'] ?>" inputmode="decimal">
                                            <input type="hidden" name="results[<?= $comp_num ?>][<?= $student['id'] ?>][school_id]" value="<?= htmlspecialchars($student['school_id']) ?>">
                                            <input type="hidden" name="results[<?= $comp_num ?>][<?= $student['id'] ?>][talent]" value="<?= htmlspecialchars($student_talent) ?>">
                                        </td>
                                        <td id="grade_<?= $student['id'] ?>">
                                            <?= $current_grade ? '<span class="grade-badge '.$gradeClass.'">'.$current_grade.'<span class="grade-point">'.$current_grade_point.'</span></span>' : '<span style="color:var(--text-muted)">—</span>' ?>
                                        </td>
                                        <td id="remark_<?= $student['id'] ?>">
                                            <?= $current_remarks ? '<span class="remark-cell">'.htmlspecialchars($current_remarks).'</span>' : '<span class="remark-empty">Enter marks</span>' ?>
                                        </td>
                                        <td id="status_<?= $student['id'] ?>">
                                            <?= $saved_marks !== '' ? '<span class="status-badge '.(($saved_marks >= PASS_THRESHOLD) ? 'status-pending' : 'status-not-pending').'"><span class="pass-indicator '.(($saved_marks >= PASS_THRESHOLD) ? 'pass-yes' : 'pass-no').'">'.(($saved_marks >= PASS_THRESHOLD) ? '✓' : '✗').'</span>'.getStatus($saved_marks).'</span>' : '<span style="color:var(--text-muted)">—</span>' ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="no-results" id="noResults_<?= $comp_num ?>"><i class="fas fa-magnifying-glass fa-2x"></i><br><br><strong>No promoted students match your search.</strong><br><small>Try adjusting filters or <a href="?filter_year=<?= $selected_year ?>&filter_comp=<?= $selected_comp ?>">clear all</a>.</small></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </form>
    <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-users-slash"></i><br><br>
            <strong>No promoted students found</strong>
            <p><?php if(!empty($_GET['results_search']) || !empty($_GET['school_filter']) || !empty($_GET['club_filter']) || !empty($_GET['talent_filter']) || $selected_comp != 0): ?>Try adjusting your filters, or <a href="?filter_year=<?= $selected_year ?>&filter_comp=<?= $selected_comp ?>">clear all</a>.<?php else: ?>Sport teachers must first upload results with status "Promoted" in their schools for students to appear here.<?php endif; ?></p>
           
        </div>
    <?php endif; ?>
</div>

<!-- ✅ CUSTOM UPLOAD CONFIRMATION MODAL -->
<div class="modal-overlay" id="uploadModal" role="dialog" aria-modal="true" aria-hidden="true">
    <div class="modal-box">
        <button class="modal-close" id="uploadModalClose" aria-label="Close">&times;</button>
        <div class="modal-header"><i class="fas fa-cloud-arrow-up"></i><h3>Confirm Upload</h3></div>
        <div class="modal-body">
            <p>Are you sure you want to upload these district results?</p>
            <div class="summary-stats">
                <span class="pending">✅ <span id="modalPendingCount">0</span> Pending (≥<?= PASS_THRESHOLD ?>%)</span><br>
                <span class="not-pending">❌ <span id="modalNotPendingCount">0</span> Not Pending (<<?= PASS_THRESHOLD ?>%)</span>
            </div>
            <p class="warning-text">⚠️ This action will save results to the district database for year <?= $selected_year ?>.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="modal-btn cancel" id="uploadModalCancel">Cancel</button>
            <button type="button" class="modal-btn confirm" id="uploadModalConfirm">Yes, Upload Results</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('liveSearch'), 
          searchLoading = document.getElementById('searchLoading'),
          PASS_THRESHOLD = <?= PASS_THRESHOLD ?>;
    const schoolFilter = document.getElementById('schoolFilter'), 
          clubFilter = document.getElementById('clubFilter'), 
          talentFilter = document.getElementById('talentFilter'),
          compFilter = document.getElementById('compFilter'),
          yearFilter = document.getElementById('yearFilter');
    
    document.querySelectorAll('.marks-input').forEach(input => { 
        input.addEventListener('input', function() { 
            const rawVal = this.value.trim();
            const marks = rawVal === '' ? '' : Math.round(parseFloat(rawVal));
            updateStudentDisplay(this.dataset.student, marks, this); 
        }); 
        input.addEventListener('focus', function() { this.select(); }); 
    });
    
    function updateStudentDisplay(studentId, marks, inputEl) {
        const gradeEl = document.getElementById(`grade_${studentId}`), 
              remarkEl = document.getElementById(`remark_${studentId}`), 
              statusEl = document.getElementById(`status_${studentId}`);
        inputEl?.classList.remove('invalid', 'pass', 'fail');
        if (marks === '' || marks === null || isNaN(marks)) { 
            gradeEl.innerHTML = '<span style="color:var(--text-muted)">—</span>'; 
            remarkEl.innerHTML = '<span class="remark-empty">Enter marks</span>'; 
            statusEl.innerHTML = '<span style="color:var(--text-muted)">—</span>'; 
            return; 
        }
        if (marks < 0 || marks > 100) { 
            inputEl?.classList.add('invalid'); 
            gradeEl.innerHTML = '<span style="color:var(--danger)">Invalid</span>'; 
            remarkEl.innerHTML = '<span class="remark-empty" style="color:var(--danger)">0-100 only</span>'; 
            statusEl.innerHTML = '<span style="color:var(--danger)">—</span>'; 
            return; 
        }
        let grade, gradeClass, gradePoint, remark;
        if (marks >= 90) { grade='A+'; gradeClass='grade-a'; gradePoint='1.0'; remark='Excellent'; } 
        else if (marks >= 75) { grade='A'; gradeClass='grade-a'; gradePoint='1.5'; remark='Very Good'; } 
        else if (marks >= 60) { grade='B+'; gradeClass='grade-b'; gradePoint='2.0'; remark='Good'; } 
        else if (marks >= 50) { grade='B'; gradeClass='grade-b'; gradePoint='2.5'; remark='Satisfactory'; } 
        else if (marks >= 40) { grade='C'; gradeClass='grade-c'; gradePoint='3.0'; remark='Fair'; } 
        else if (marks >= 30) { grade='D'; gradeClass='grade-d'; gradePoint='3.5'; remark='Poor'; } 
        else if (marks >= 20) { grade='E'; gradeClass='grade-d'; gradePoint='4.0'; remark='Unsatisfactory'; } 
        else { grade='F'; gradeClass='grade-f'; gradePoint='4.5'; remark='Failure'; }
        
        const isPass = marks >= PASS_THRESHOLD, statusClass = isPass ? 'status-pending' : 'status-not-pending', passClass = isPass ? 'pass-yes' : 'pass-no';
        inputEl?.classList.add(isPass ? 'pass' : 'fail');
        gradeEl.innerHTML = `<span class="grade-badge ${gradeClass}">${grade}<span class="grade-point">${gradePoint}</span></span>`; 
        remarkEl.innerHTML = `<span class="remark-cell">${remark}</span>`; 
        statusEl.innerHTML = `<span class="status-badge ${statusClass}"><span class="pass-indicator ${passClass}">${isPass ? '✓' : '✗'}</span>${isPass ? 'Pending' : 'Not Pending'}</span>`;
    }

    function highlightMatch(text, query) {
        if (!query) return text;
        return text.replace(new RegExp(`(${query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi'), '<span class="search-match">$1</span>');
    }

    function filterAllTables(query) {
        const q = query.trim().toLowerCase();
        document.querySelectorAll('[id^="tableBody_"]').forEach(tbody => {
            const compId = tbody.id.split('_')[1];
            const rows = tbody.querySelectorAll('tr');
            const noResults = document.getElementById('noResults_' + compId);
            let visibleCount = 0;
            rows.forEach(row => {
                const username = row.dataset.username || '';
                const studentName = row.dataset.studentName || '';
                const nameEl = row.querySelector('.student-name');
                const usernameEl = row.querySelector('.username-cell');
                const matches = !q || username.includes(q) || studentName.includes(q);
                if (matches) {
                    row.classList.remove('filtered');
                    if(q && nameEl) nameEl.innerHTML = highlightMatch(nameEl.textContent, q);
                    if(q && usernameEl) usernameEl.innerHTML = highlightMatch(usernameEl.textContent, q);
                    visibleCount++;
                } else {
                    row.classList.add('filtered');
                    if(nameEl && nameEl.dataset.original) nameEl.innerHTML = nameEl.dataset.original;
                    if(usernameEl && usernameEl.dataset.original) usernameEl.innerHTML = usernameEl.dataset.original;
                }
            });
            if (q && rows.length > 0) {
                rows.forEach(row => {
                    const n = row.querySelector('.student-name'), u = row.querySelector('.username-cell');
                    if(n && !n.dataset.original) n.dataset.original = n.innerHTML;
                    if(u && !u.dataset.original) u.dataset.original = u.innerHTML;
                });
            }
            if(noResults) noResults.classList.toggle('visible', visibleCount === 0 && q);
        });
    }

    let searchTimeout;
    if (searchInput) {
        searchInput.addEventListener('input', function(e) {
            clearTimeout(searchTimeout);
            searchLoading.classList.add('active');
            searchTimeout = setTimeout(() => {
                filterAllTables(e.target.value);
                searchLoading.classList.remove('active');
            }, 250);
        });
    }

    [schoolFilter, clubFilter, talentFilter, compFilter, yearFilter].forEach(el => { 
        if(el) el.addEventListener('change', function(){ 
            // Auto-submit form when filters change
            document.getElementById('searchForm').submit();
        }); 
    });

    const uploadBtn = document.getElementById('uploadBtn'), bulkUploadForm = document.getElementById('bulkUploadForm');
    const uploadModal = document.getElementById('uploadModal'), uploadModalClose = document.getElementById('uploadModalClose'), uploadModalCancel = document.getElementById('uploadModalCancel'), uploadModalConfirm = document.getElementById('uploadModalConfirm');
    
    if (uploadBtn && uploadModal && bulkUploadForm) {
        uploadBtn.addEventListener('click', function(e) {
            e.preventDefault();
            const inputs = document.querySelectorAll('.marks-input');
            let hasInvalid = false, hasAnyValue = false, invalidFields = [];
            inputs.forEach(input => {
                const val = input.value.trim();
                if(val !== '' && val !== null) hasAnyValue = true;
                const num = isNaN(parseFloat(val)) ? false : Math.round(parseFloat(val));
                if(val !== '' && (num === false || num < 0 || num > 100)) {
                    input.classList.add('invalid'); hasInvalid = true;
                    invalidFields.push(input.closest('tr')?.querySelector('.student-name')?.textContent || 'Unknown');
                }
            });
            if(!hasAnyValue) return showNotification('⚠️ Enter marks for at least one student.', 'error');
            if(hasInvalid) return showNotification(`⚠️ Invalid marks: ${invalidFields.slice(0,3).join(', ')}${invalidFields.length>3?'...':''}`, 'error');
            
            document.getElementById('modalPendingCount').textContent = document.querySelectorAll('.status-pending').length;
            document.getElementById('modalNotPendingCount').textContent = document.querySelectorAll('.status-not-pending').length;
            uploadModal.classList.add('active'); document.body.style.overflow = 'hidden';
        });
    }
    
    function closeUploadModal() { uploadModal.classList.remove('active'); document.body.style.overflow = ''; }
    uploadModalClose?.addEventListener('click', closeUploadModal);
    uploadModalCancel?.addEventListener('click', closeUploadModal);
    uploadModal?.addEventListener('click', e => { if(e.target === uploadModal) closeUploadModal(); });
    document.addEventListener('keydown', e => { if(e.key === 'Escape' && uploadModal.classList.contains('active')) closeUploadModal(); });
    uploadModalConfirm?.addEventListener('click', () => { closeUploadModal(); bulkUploadForm.submit(); });
    
    function showNotification(msg, type='success') { 
        const existing = document.querySelector('.notification-toast'); 
        if(existing) existing.remove(); 
        const toast = document.createElement('div'); 
        toast.className = `notification-toast message ${type}`; 
        toast.innerHTML = `<i class="fas ${type==='success'?'fa-circle-check':'fa-circle-exclamation'}"></i> <span>${msg.replace(/\n/g,'<br>')}</span>`; 
        document.body.appendChild(toast); 
        setTimeout(()=>{ toast.style.opacity='0'; toast.style.transform='translateX(20px)'; setTimeout(()=>toast.remove(),300); },5000); 
    }
    <?php foreach ($messages as $msg): ?> showNotification(<?= json_encode($msg['text']) ?>, <?= json_encode($msg['type']) ?>); <?php endforeach; ?>
});
</script>               
</body> 
</html>