<?php
// --- ENFORCE SECURE PERSISTENT LOGIN SESSION LOOP (30 DAYS Lifespan) ---
if (session_status() === PHP_SESSION_NONE) { 
    $lifespan = 30 * 24 * 60 * 60; // 30 Days in seconds
    ini_set('session.cookie_lifetime', $lifespan);
    ini_set('session.gc_maxlifetime', $lifespan);
    session_set_cookie_params($lifespan, '/');
    session_start(); 
}

// --- CORRECT RELATIVE PATH TO STEP BACK OUT TO BACKEND FOLDER ---
include('../backend/db_config.php');

// Security Gate - Verifies alignment to the adviser role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'adviser') {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$current_page = basename($_SERVER['PHP_SELF']);

// --- INLINE NOTIFICATION UPDATER STATE TRIGGER FOR ADVISER SIDE DIRECTORY ---
if (isset($_GET['action']) && $_GET['action'] === 'clear_adviser_notifications') {
    header('Content-Type: application/json');
    mysqli_query($conn, "UPDATE notifications SET is_read = 1 WHERE user_id = '$user_id' AND user_role = 'adviser' AND is_read = 0");
    echo json_encode(['status' => 'success']);
    exit();
}

// --- AJAX LIVE REPOSITORY QUERY RESPONDER MATRIX ---
if (isset($_GET['ajax_search'])) {
    $search = mysqli_real_escape_string($conn, trim($_GET['search']));
    $year = mysqli_real_escape_string($conn, trim($_GET['year']));
    $adviser = mysqli_real_escape_string($conn, trim($_GET['adviser']));
    $tab = mysqli_real_escape_string($conn, trim($_GET['tab'] ?? 'all'));
    $highlight = isset($_GET['highlight']) ? intval($_GET['highlight']) : 0;
    
    // Auto-sync with DB structure
    $columns_query = mysqli_query($conn, "SHOW COLUMNS FROM capstone_archive");
    $cols = [];
    while($c = mysqli_fetch_assoc($columns_query)) { $cols[] = $c['Field']; }
    $titleCol   = in_array('project_title', $cols) ? 'project_title' : 'title';
    $adviserCol = in_array('adviser_name', $cols) ? 'adviser_name' : 'adviser';
    $yearCol    = in_array('year', $cols) ? 'year' : 'year_published';
    $classCol   = in_array('classification', $cols) ? 'classification' : 'category';

    $query = "SELECT * FROM capstone_archive WHERE 1=1";
    if (!empty($search)) $query .= " AND $titleCol LIKE '$search%'";
    if (!empty($year)) $query .= " AND $yearCol = '$year'";
    if (!empty($adviser)) $query .= " AND $adviserCol = '$adviser'";
    if ($tab === 'best') $query .= " AND LOWER($classCol) LIKE '%best%'";
    if ($tab === 'regular' || $tab === 'standard') $query .= " AND (LOWER($classCol) NOT LIKE '%best%' OR $classCol IS NULL OR $classCol = '')";
    
    $query .= " ORDER BY id DESC";
    $result = mysqli_query($conn, $query);

    if (mysqli_num_rows($result) > 0) {
        while ($row = mysqli_fetch_assoc($result)) {
            $dbId = $row['id'];
            $dbTitle = $row[$titleCol] ?? 'Untitled';
            $dbAdviser = $row[$adviserCol] ?? 'N/A';
            $dbYear = $row[$yearCol] ?? 'N/A';
            $dbClass = strtolower(trim($row[$classCol] ?? ''));
            $dbFile = $row['file_path'] ?? $row['file'] ?? '';

            $isBest = (strpos($dbClass, 'best') !== false);
            
            $cat_html = $isBest 
                ? '<span class="px-4 py-2 rounded-full bg-amber-500/10 text-amber-400 text-[9px] font-black border border-amber-500/20 uppercase tracking-wider inline-block">🏆 Best Project</span>'
                : '<span class="px-4 py-2 rounded-full bg-emerald-500/10 text-emerald-400 text-[9px] font-black border border-emerald-500/20 uppercase tracking-wider inline-block">Standard Project</span>';

            $row_json = htmlspecialchars(json_encode([
                'title' => $dbTitle,
                'adviser' => $dbAdviser,
                'year' => $dbYear,
                'category' => $isBest ? 'best' : 'regular',
                'abstract' => $row['abstract'] ?? '',
                'file_path' => $dbFile
            ]), ENT_QUOTES, 'UTF-8');

            $fileName = basename($dbFile); 
            $direct_path = '/cpmmis/uploads/archive/' . $fileName;

            $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            if (in_array($extension, ['doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx'])) {
                $view_url = "https://docs.google.com/viewer?url=" . urlencode("http://" . $_SERVER['HTTP_HOST'] . $direct_path) . "&embedded=true";
            } else {
                $view_url = $direct_path;
            }

            $highlightClass = ($dbId == $highlight) ? 'bg-indigo-900/40 border-l-4 border-indigo-500 animate-pulse' : '';

            echo "<tr id='row-$dbId' class='hover:bg-white/[0.02] transition-all group $highlightClass'>
                    <td class='px-4 sm:px-10 py-4 sm:py-6'>
                        <span class='font-extrabold text-white uppercase text-xs block mb-1 hover:text-emerald-400 transition-colors cursor-pointer' onclick=\"viewCapstone($row_json)\">".htmlspecialchars($dbTitle)."</span>
                    </td>
                    <td class='px-4 sm:px-10 py-4 sm:py-6 text-center text-xs font-bold text-slate-300 uppercase'>".htmlspecialchars($dbAdviser)."</td>
                    <td class='px-4 sm:px-10 py-4 sm:py-6 text-center text-xs font-bold text-slate-400'>".$dbYear."</td>
                    <td class='px-4 sm:px-10 py-4 sm:py-6 text-center'>$cat_html</td>
                    <td class='px-4 sm:px-10 py-4 sm:py-6 text-right pr-12'>
                        <div class='flex justify-end gap-2 relative z-20'>";
            
            if (!empty($dbFile)) {
                $file_title = htmlspecialchars(addslashes($dbTitle));
                echo "<button onclick=\"openFileViewer('$view_url', '$file_title', '$extension')\" class='inline-flex items-center justify-center w-10 h-10 rounded-xl bg-white/5 border border-white/5 text-slate-400 hover:bg-emerald-600 hover:text-white transition shadow-sm'>
                        <i class='fas fa-eye text-xs'></i>
                      </button>
                      <a href='$view_url' download class='inline-flex items-center justify-center w-10 h-10 rounded-xl bg-emerald-500/10 border border-emerald-500/10 text-emerald-400 hover:bg-emerald-600 hover:text-white transition shadow-sm'>
                        <i class='fas fa-download text-xs'></i>
                      </a>";
            } else {
                echo "<button disabled title='No file uploaded' class='inline-flex items-center justify-center w-10 h-10 rounded-xl bg-white/5 border border-white/5 text-slate-600 cursor-not-allowed'>
                        <i class='fas fa-file-excel text-xs'></i>
                      </button>";
            }

            echo "      </div>
                    </td>
                  </tr>";
        }
    } else {
        echo "<tr><td colspan='5' class='py-24 text-center text-slate-500 uppercase text-[10px] font-black italic tracking-widest bg-transparent'>No matching records identified inside repository</td></tr>";
    }
    exit(); 
}

// Fetch primary adviser information
$adviser_query = mysqli_query($conn, "SELECT * FROM adviser WHERE id = '$user_id' LIMIT 1");
$adviser_data = mysqli_fetch_assoc($adviser_query);

$adviser_name = $adviser_data['full_name'] ?? 'Adviser';
$adviser_email = $adviser_data['email'] ?? 'No email registered';

// Metrics Counts Summary Array
$total_archived = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM capstone_archive"))['total'];
$best_count = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM capstone_archive WHERE category = 'best'"))['total'];
$standard_count = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM capstone_archive WHERE category = 'regular' OR category = 'standard' OR category IS NULL OR category = ''"))['total'];

// Distribute tracking list drop selectors
$years_query = mysqli_query($conn, "SELECT DISTINCT year FROM capstone_archive ORDER BY year DESC");
$advisers_list_query = mysqli_query($conn, "SELECT DISTINCT adviser FROM capstone_archive WHERE adviser IS NOT NULL AND adviser != '' ORDER BY adviser ASC");
$registered_advisers = [];
while($adv = mysqli_fetch_assoc($advisers_list_query)) { $registered_advisers[] = $adv['adviser']; }

// Activity Logs (For the Login Activity modal)
$logins_q = mysqli_query($conn, "SELECT * FROM login_logs WHERE user_id = '$user_id' AND role = 'adviser' ORDER BY login_time DESC LIMIT 5");

// --- HELPER FUNCTION FOR RELATIVE TIME SYSTEM ---
function getRelativeTime($timestamp) {
    if (!$timestamp) return "";
    $time = is_numeric($timestamp) ? $timestamp : strtotime($timestamp);
    $current_time = time();
    $diff = $current_time - $time;
    if ($diff < 1) return 'now';
    $intervals = [31536000=>' year',2592000=>' month',604800=>' week',86400=>' day',3600=>' hour',60=>' minute'];
    foreach ($intervals as $secs => $str) {
        $d = $diff / $secs;
        if ($d >= 1) { $r = round($d); return $r . $str . ($r > 1 ? 's' : ''); }
    }
    return $diff . ' second' . ($diff > 1 ? 's' : '');
}

// --- METRICS UNREAD BASELINE RECOVERY ENGINE EXCLUDES DELETED ADVISERS ---
$unread_q = mysqli_query($conn, "SELECT COUNT(*) as unread FROM notifications WHERE is_read = 0 AND user_id = '$user_id' AND user_role = 'adviser'");
$unread_count = mysqli_fetch_assoc($unread_q)['unread'] ?? 0;

// --- HELPER: Determine notification redirects ---
function getTargetPage($message, $ref_id = 0) {
    $param = ($ref_id > 0) ? "?highlight=" . $ref_id : "";
    if (stripos($message, 'advisership') !== false || stripos($message, 'group request') !== false || stripos($message, 'registered') !== false) {
        return "group_requests.php" . $param;
    } elseif (stripos($message, 'submission') !== false || stripos($message, 'submitted') !== false || stripos($message, 'chapter') !== false || stripos($message, 'uploaded') !== false) {
        return "submissions.php" . $param;
    } elseif (stripos($message, 'meeting') !== false || stripos($message, 'consultation') !== false) {
        return "meetings.php" . $param;
    } elseif (stripos($message, 'archive') !== false || stripos($message, 'archived') !== false) {
        return "archive_view.php" . $param;
    }
    return "adviser_dashboard.php" . $param;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Archive Vault | CPMMIS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
        
        :root {
            --chmsu-green: #10b981;
            --chmsu-orange: #f59e0b;
            --chmsu-blue: #3b82f6;
            --bg-deep: #030712;
        }

        body { 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            background-color: var(--bg-deep); 
            background-image: radial-gradient(rgba(255, 255, 255, 0.015) 1px, transparent 0);
            background-size: 32px 32px;
            color: #f8fafc; 
            overflow-x: hidden; 
        }
        
        .ambient-glow { 
            position: fixed; top: -10%; right: -10%; width: 600px; height: 600px; 
            background: radial-gradient(circle, rgba(16, 185, 129, 0.06) 0%, transparent 70%); 
            z-index: -1; filter: blur(80px); pointer-events: none; 
        }

        aside { 
            width: 5.5rem; transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1); 
            background: rgba(255, 255, 255, 0.02); backdrop-filter: blur(40px) saturate(180%);
            border-right: 1px solid rgba(255, 255, 255, 0.05); height: 100vh; position: fixed; z-index: 150; 
            display: flex; flex-direction: column; padding: 1.25rem 0; overflow: hidden; 
        }
        aside:hover { width: 17rem; background: rgba(3, 7, 18, 0.98); border-right-color: rgba(16, 185, 129, 0.15); }

        .logo-section { display: flex; flex-direction: row; align-items: center; padding: 1.5rem 0; margin-bottom: 2.5rem; transition: all 0.3s ease; width: 100%; justify-content: flex-start; padding-left: 1.35rem; }
        .brand-text-container { max-width: 0; opacity: 0; overflow: hidden; white-space: nowrap; transition: all 0.3s ease; width: 100%; }
        aside:hover .brand-text-container { max-width: 200px; opacity: 1; margin-left: 1rem; }
        .brand-text { font-size: 1.25rem; font-weight: 800; color: white; letter-spacing: -0.025em; width: 100%; }

        .sidebar-link { display: flex; align-items: center; gap: 1.25rem; padding: 1rem 1.45rem; border-radius: 1rem; transition: all 0.3s ease; color: #475569; width: 100%; justify-content: flex-start; }
        .sidebar-text { opacity: 0; display: none; font-weight: 800; font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.05em; white-space: nowrap; }
        aside:hover .sidebar-text { opacity: 1; display: inline; }
        .sidebar-link:hover { background-color: rgba(255, 255, 255, 0.04); color: #f8fafc; }
        .sidebar-link.active { background: var(--chmsu-green) !important; color: white !important; box-shadow: 0 10px 15px -3px rgba(16, 185, 129, 0.25); }

        .premium-card { background: rgba(255, 255, 255, 0.02); backdrop-filter: blur(40px) saturate(180%); border: 1px solid rgba(255, 255, 255, 0.05); }
        .stat-card { transition: all 0.3s ease; border: 1px solid rgba(255, 255, 255, 0.03); background: rgba(255, 255, 255, 0.01); backdrop-filter: blur(20px); }
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 15px 30px rgba(0,0,0,0.4); border-color: rgba(16, 185, 129, 0.3); }

        #settings-drawer { transform: translateX(100%); transition: transform 0.4s cubic-bezier(0.4, 0, 0.2, 1); background: rgba(3, 7, 18, 0.98); backdrop-filter: blur(40px); border-left: 1px solid rgba(255, 255, 255, 0.08); }
        #settings-drawer.open { transform: translateX(0); }

        .icon-tooltip { position: relative; }
        .icon-tooltip:hover::after { content: attr(data-tip); position: absolute; top: 110%; left: 50%; transform: translateX(-50%); background: #1e293b; color: white; padding: 6px 12px; border-radius: 8px; font-size: 9px; font-weight: 800; text-transform: uppercase; white-space: nowrap; z-index: 1000; display: block; }
        
        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.08); border-radius: 10px; }
        
        @keyframes scale-in { from { opacity: 0; transform: scale(0.95) translateY(-10px); } to { opacity: 1; transform: scale(1) translateY(0); } }
        .animate-scale-in { animation: scale-in 0.2s ease-out; }
        .sidebar-toggle-btn {
            display: none;
            position: fixed; top: 0.75rem; left: 0.75rem; z-index: 160;
            width: 2.5rem; height: 2.5rem; border-radius: 0.75rem;
            background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1);
            color: #94a3b8; align-items: center; justify-content: center; cursor: pointer;
            transition: all 0.2s ease;
        }
        .sidebar-toggle-btn:hover { background: rgba(255,255,255,0.1); color: #f8fafc; }
        @media (max-width: 767px) {
            .sidebar-toggle-btn { display: flex; }
            aside.sidebar {
                transform: translateX(-100%); width: 17rem !important;
                background: rgba(3, 7, 18, 0.98) !important; z-index: 155 !important;
                transition: transform 0.3s cubic-bezier(0.4,0,0.2,1) !important;
                border-right-color: rgba(16,185,129,0.15) !important;
            }
            aside.sidebar:hover { width: 17rem !important; }
            aside.sidebar.open { transform: translateX(0); }
            aside.sidebar .brand-text-container { max-width: 200px !important; opacity: 1 !important; margin-left: 1rem !important; }
            aside.sidebar .sidebar-text { opacity: 1 !important; display: inline !important; }
            .sidebar-backdrop {
                display: none; position: fixed; inset: 0;
                background: rgba(0,0,0,0.6); backdrop-filter: blur(4px); z-index: 145;
            }
            .sidebar-backdrop.open { display: block; }
        }
    </style>
</head>
<body class="min-h-screen flex">

    <div class="ambient-glow"></div>

    <button class="sidebar-toggle-btn" id="sidebar-toggle" onclick="toggleSidebar()" aria-label="Toggle sidebar">
        <i class="fas fa-bars text-sm"></i>
    </button>
    <div class="sidebar-backdrop" id="sidebar-backdrop" onclick="toggleSidebar()"></div>

    <div id="toast-container" class="fixed top-5 left-1/2 -translate-x-1/2 z-[999] transform -translate-y-20 transition-all duration-500 opacity-0 pointer-events-none">
        <div class="bg-slate-950 text-white px-8 py-4 rounded-[2rem] shadow-2xl flex items-center gap-4 border border-emerald-500/20">
            <div class="w-8 h-8 rounded-full bg-emerald-500 flex items-center justify-center"><i id="toast-icon" class="fas fa-check text-xs text-white"></i></div>
            <p id="toast-message" class="text-white font-black uppercase tracking-widest text-[10px]">Matrix System Status Refined</p>
        </div>
    </div>

    <aside class="group sidebar" id="sidebar"> 
        <div class="logo-section transition-all duration-300">
            <div class="bg-white p-2 rounded-xl shadow-lg flex-none flex items-center justify-center w-12 h-12">
                <img src="../chmsu.png" class="w-10 h-10 object-contain shrink-0" alt="CHMSU Logo">
            </div>
            <div class="brand-text-container">
                <span class="brand-text">CPMMIS</span>
            </div>
        </div>
        
        <nav class="flex-1 space-y-2 px-3">
            <a href="adviser_dashboard.php" class="sidebar-link">
                <i class="fas fa-th-large w-5 text-center text-sm"></i>
                <span class="sidebar-text">Dashboard</span>
            </a>
            <a href="group_requests.php" class="sidebar-link">
                <i class="fas fa-user-plus w-5 text-center text-sm"></i>
                <span class="sidebar-text">Group Requests</span>
            </a>
            <a href="archive_view.php" class="sidebar-link active">
                <i class="fas fa-archive w-5 text-center text-sm"></i>
                <span class="sidebar-text">Archive</span>
            </a>
            <a href="groups.php" class="sidebar-link">
                <i class="fas fa-users w-5 text-center text-sm"></i>
                <span class="sidebar-text">Groups</span>
            </a>
            <a href="submissions.php" class="sidebar-link">
                <i class="fas fa-tasks w-5 text-center text-sm"></i>
                <span class="sidebar-text">Tasks & Submissions</span>
            </a>
            <a href="meetings.php" class="sidebar-link">
                <i class="fas fa-handshake w-5 text-center text-sm"></i>
                <span class="sidebar-text">Consultations</span>
            </a>
            
        </nav>
    </aside>

    <main class="flex-1 ml-0 md:ml-24 p-6 sm:p-8 lg:p-12 space-y-6 sm:space-y-10">
        
        <nav class="premium-card rounded-[2.5rem] px-4 sm:px-8 py-4 flex flex-wrap justify-between items-center gap-2 shadow-2xl relative z-[100]">
            <div class="min-w-0 flex-1">
                <p class="text-[10px] font-black text-emerald-400 uppercase tracking-[0.2em] mb-1">Authenticated Adviser Workspace</p>
                <h2 class="text-lg sm:text-xl font-black text-white uppercase tracking-tight truncate">Archive Repository</h2>
            </div>
            
            <div class="flex items-center gap-3 shrink-0">
                <div class="relative nav-icon-container">
                    <button onclick="handleNotifClick()" data-tip="Notifications" class="icon-tooltip w-12 h-12 rounded-2xl bg-white/5 border border-white/5 flex items-center justify-center hover:bg-white/10 transition relative shadow-sm">
                        <i class="fas fa-bell text-emerald-400"></i>
                        <?php if($unread_count > 0): ?><span id="notif-badge" class="absolute -top-1 -right-1 w-5 h-5 bg-red-500 text-white text-[9px] font-black rounded-full border-4 border-slate-950 flex items-center justify-center"><?php echo $unread_count; ?></span><?php endif; ?>
                    </button>
                    
                    <div id="notif-popover" class="hidden absolute right-0 mt-3 w-80 bg-slate-900/95 backdrop-blur-2xl rounded-[2.2rem] shadow-2xl border border-white/5 z-[250] overflow-hidden animate-scale-in">
                        <div class="p-6 bg-white/5 border-b border-white/5 flex justify-between items-center"><h4 class="text-[10px] font-black uppercase text-white tracking-widest leading-none">Notifications</h4></div>
                        <div class="max-h-80 overflow-y-auto p-4 space-y-3 custom-scrollbar">
                            <?php 
                            $notif_list_query = "SELECT * FROM notifications WHERE user_id = '$user_id' AND user_role = 'adviser' ORDER BY id DESC LIMIT 10";
                            $notif_list = mysqli_query($conn, $notif_list_query);
                            if($notif_list && mysqli_num_rows($notif_list) > 0): 
                                
    $all_notifs = [];
    while($row = mysqli_fetch_assoc($notif_list)) { $all_notifs[] = $row; }
    $new_notifs = array_filter($all_notifs, function($n) { return $n['is_read'] == 0; });
    $recent_notifs = array_filter($all_notifs, function($n) { return $n['is_read'] == 1; });
    $notif_groups = [
        ['label' => 'New', 'items' => $new_notifs, 'color' => 'emerald'],
        ['label' => 'Recent', 'items' => $recent_notifs, 'color' => 'slate']
    ];
    foreach($notif_groups as $notif_group_data):
        if(count($notif_group_data['items']) > 0):
?>
<div class="px-2 py-1 mt-1 mb-2"><p class="text-[9px] font-black uppercase text-<?php echo $notif_group_data['color']; ?>-400 tracking-widest"><?php echo $notif_group_data['label']; ?></p></div>
<?php foreach($notif_group_data['items'] as $n):
                                    $msg = $n['message'];
                                    $is_unread = ($n['is_read'] == 0);
                                    if (!$is_unread) {
                                        $msg = preg_replace('/^New /i', '', $msg);
                                    }
                                    $raw_time = getRelativeTime($n['created_at']);
                                    $time_display = (strtolower($raw_time) === 'now' || strtolower($raw_time) === 'just now') ? "JUST NOW" : $raw_time . " ago";
                                    $link = getTargetPage($msg, $n['reference_id'] ?? 0);
                                    
                                    $action_label = "System Movement";
                                    $icon_markup = '<i class="fas fa-info-circle"></i>';
                                    $color = 'blue';
                                    $is_archive_alert = false;
                                    
                                    if (stripos($n['message'], 'registered') !== false || stripos($n['message'], 'group request') !== false || stripos($n['message'], 'advisership') !== false) {
                                        $action_label = "Group Advisership Request";
                                        $icon_markup = '<i class="fas fa-user-plus"></i>';
                                        $color = 'amber';
                                    } elseif (stripos($n['message'], 'submission') !== false || stripos($n['message'], 'submitted') !== false || stripos($n['message'], 'chapter') !== false) {
                                        $action_label = "Submission Status";
                                        $icon_markup = '<i class="fas fa-clipboard-list"></i>';
                                        $color = 'sky';
                                    } elseif (stripos($n['message'], 'meeting') !== false || stripos($n['message'], 'consultation') !== false) {
                                        $action_label = "Meeting Request";
                                        $icon_markup = '<i class="fas fa-handshake"></i>';
                                        $color = 'purple';
                                    } elseif (stripos($n['message'], 'archived') !== false || stripos($n['message'], 'archive') !== false) {
                                        $action_label = "Capstone Archive";
                                        $icon_markup = '<i class="fas fa-archive"></i>';
                                        $color = 'teal';
                                        $is_archive_alert = true;
                                    }

                                    $themes = [
                                        'blue' => ['text-blue-400', 'group-hover/item:text-blue-300', 'border-blue-500/30', 'bg-blue-500/5', 'bg-blue-500', 'bg-blue-500/10 text-blue-400'],
                                        'emerald' => ['text-emerald-400', 'group-hover/item:text-emerald-300', 'border-emerald-500/30', 'bg-emerald-500/5', 'bg-emerald-500', 'bg-emerald-500/10 text-emerald-400'],
                                        'rose' => ['text-rose-400', 'group-hover/item:text-rose-300', 'border-rose-500/30', 'bg-rose-500/5', 'bg-rose-500', 'bg-rose-500/10 text-rose-400'],
                                        'amber' => ['text-amber-400', 'group-hover/item:text-amber-300', 'border-amber-500/30', 'bg-amber-500/5', 'bg-amber-500', 'bg-amber-500/10 text-amber-400'],
                                        'indigo' => ['text-indigo-400', 'group-hover/item:text-indigo-300', 'border-indigo-500/30', 'bg-indigo-500/5', 'bg-indigo-500', 'bg-indigo-500/10 text-indigo-400'],
                                        'purple' => ['text-purple-400', 'group-hover/item:text-purple-300', 'border-purple-500/30', 'bg-purple-500/5', 'bg-purple-500', 'bg-purple-500/10 text-purple-400'],
                                        'sky' => ['text-sky-400', 'group-hover/item:text-sky-300', 'border-sky-500/30', 'bg-sky-500/5', 'bg-sky-500', 'bg-sky-500/10 text-sky-400'],
                                        'teal' => ['text-teal-400', 'group-hover/item:text-teal-300', 'border-teal-500/30', 'bg-teal-500/5', 'bg-teal-500', 'bg-teal-500/10 text-teal-400']
                                    ];
                                    list($un_title, $un_hover, $un_border, $un_bg, $un_badge, $icon_theme) = $themes[$color];

                                    // Dynamic Live Status Indicator Extraction Logic
                                    $status_badge = '';
                                    if (stripos($n['message'], 'registered') !== false || stripos($n['message'], 'advisership') !== false) {
                                        $msg_parts = explode(': ', $msg); $extracted_username = mysqli_real_escape_string($conn, trim(end($msg_parts)));
                                        $check_status_q = mysqli_query($conn, "SELECT status FROM `group` WHERE username = '$extracted_username' LIMIT 1");
                                        $live_status = ($check_status_q && mysqli_num_rows($check_status_q) > 0) ? strtolower(mysqli_fetch_assoc($check_status_q)['status']) : 'pending';

                                        if ($live_status === 'active' || $live_status === 'approved' || $live_status === 'accepted') {
                                            $status_badge = '<span class="text-[7px] font-black text-emerald-400 uppercase tracking-tight bg-emerald-500/10 px-2 py-0.5 rounded-md">Approved</span>';
                                        } elseif ($live_status === 'declined' || $live_status === 'rejected') {
                                            $status_badge = '<span class="text-[7px] font-black text-rose-400 uppercase tracking-tight bg-rose-500/10 px-2 py-0.5 rounded-md">Declined</span>';
                                        } else {
                                            $status_badge = '<span class="text-[7px] font-black text-amber-400 uppercase tracking-tight bg-amber-500/10 px-2 py-0.5 rounded-md">Pending</span>';
                                        }
                                    }
                            ?>
                                <a href="<?php echo $link; ?>" class="p-3 rounded-2xl bg-white/5 border <?php echo $is_unread ? "$un_border $un_bg" : 'border-white/5'; ?> flex items-center gap-4 hover:bg-white/10 block transition-all group/item">
                                    <div class="w-8 h-8 rounded-full flex items-center justify-center text-[10px] shrink-0 <?php echo $icon_theme; ?> transition-all shadow-sm">
                                        <?php echo $icon_markup; ?>
                                    </div>
                                    <div class="flex-1 text-left min-w-0">
                                        <div class="flex justify-between items-center w-full gap-2 mb-0.5">
                                            <p class="text-[10px] font-black <?php echo $is_unread ? "$un_title $un_hover" : 'text-slate-300 group-hover/item:text-white'; ?> uppercase tracking-tight transition-colors truncate"><?php echo $action_label; ?></p>
                                            <div class="shrink-0 flex gap-2 items-center">
                                                <?php if(!empty($status_badge)): ?><?php echo $status_badge; ?><?php endif; ?>
                                                <?php if($is_unread): ?><span class="text-[7px] font-black text-white uppercase tracking-tight <?php echo $un_badge; ?> px-1.5 py-0.5 rounded-md animate-pulse shadow-md">NEW</span><?php endif; ?>
                                            </div>
                                        </div>
                                        <p class="text-[9px] font-bold text-slate-400 mt-0.5 uppercase tracking-tight line-clamp-2">
                                            <?php echo preg_replace('/^(NEW )/i', '<span class="text-emerald-400">$1</span>', htmlspecialchars($msg)); ?>
                                        </p>
                                        <p class="text-[7px] text-slate-500 uppercase font-black mt-1.5 tracking-wider">
                                            <?php echo $time_display; ?>
                                        </p>
                                    </div>
                                </a>
                            <?php endforeach; endif; endforeach; else: ?><p class="text-center py-10 text-slate-500 text-[10px] font-bold uppercase italic">No tracking entries</p><?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="relative nav-icon-container">
                    <button onclick="toggleSettingsDropdown()" data-tip="Settings" class="icon-tooltip w-12 h-12 rounded-2xl bg-white/5 border border-white/5 flex items-center justify-center hover:bg-white/10 transition relative shadow-sm"><i class="fas fa-cog text-emerald-400"></i></button>
                    <div id="settings-popover" class="hidden absolute right-0 mt-3 w-64 bg-slate-900/95 backdrop-blur-2xl rounded-[2rem] shadow-2xl border border-white/5 z-[250] overflow-hidden animate-scale-in">
                        <div class="p-2">
                            <button onclick="openSettingsDrawer()" class="w-full flex items-center gap-4 p-5 hover:bg-white/5 transition rounded-2xl group text-left">
                                <div class="w-8 h-8 rounded-lg bg-white/5 text-slate-400 flex items-center justify-center group-hover:bg-emerald-600 group-hover:text-white transition-all"><i class="fas fa-sliders-h text-xs"></i></div>
                                <p class="text-[11px] font-black uppercase text-slate-200 tracking-tight">Settings and Privacy</p>
                            </button>
                            <div class="h-px bg-white/5 my-1 mx-4"></div>
                            <a href="../backend/auth/logout.php" class="w-full flex items-center gap-4 p-5 hover:bg-rose-950/20 transition rounded-2xl group text-left text-rose-400 font-black uppercase text-[11px]"><div class="w-8 h-8 rounded-lg bg-rose-500/10 text-rose-400 flex items-center justify-center group-hover:bg-rose-600 group-hover:text-white transition-all"><i class="fas fa-sign-out-alt text-xs"></i></div>Logout</a>
                        </div>
                    </div>
                </div>
            </div>
        </nav>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6">
            <div class="stat-card p-4 sm:p-8 rounded-[2.5rem] flex items-center justify-between shadow-xl">
                <div class="min-w-0 flex-1"><p class="text-[10px] font-black text-slate-500 uppercase tracking-widest mb-1 truncate">Total Entries</p><h2 class="text-3xl font-black text-white"><?php echo $total_archived; ?></h2></div>
                <div class="w-14 h-14 bg-blue-500/10 text-blue-400 rounded-3xl flex items-center justify-center text-xl shadow-inner shrink-0"><i class="fas fa-database"></i></div>
            </div>
            <div class="stat-card p-4 sm:p-8 rounded-[2.5rem] flex items-center justify-between shadow-xl border-amber-500/10">
                <div class="min-w-0 flex-1"><p class="text-[10px] font-black text-slate-500 uppercase tracking-widest mb-1 truncate">Best Projects</p><h2 class="text-3xl font-black text-white"><?php echo $best_count; ?></h2></div>
                <div class="w-14 h-14 bg-amber-500/10 text-amber-400 rounded-3xl flex items-center justify-center text-xl shadow-inner shrink-0"><i class="fas fa-trophy"></i></div>
            </div>
            <div class="stat-card p-4 sm:p-8 rounded-[2.5rem] flex items-center justify-between shadow-xl border-emerald-500/10">
                <div class="min-w-0 flex-1"><p class="text-[10px] font-black text-slate-500 uppercase tracking-widest mb-1 truncate">Standard</p><h2 class="text-3xl font-black text-white"><?php echo $standard_count; ?></h2></div>
                <div class="w-14 h-14 bg-emerald-500/10 text-emerald-400 rounded-3xl flex items-center justify-center text-xl shadow-inner shrink-0"><i class="fas fa-file-alt"></i></div>
            </div>
        </div>

        <div class="sticky top-0 z-50 -mx-4 px-4 py-3 bg-gradient-to-b from-[#030712] via-[#030712]/90 to-transparent backdrop-blur-md">
            <nav class="premium-card rounded-[2.5rem] px-8 py-4 flex flex-wrap justify-between items-center shadow-2xl gap-4 bg-slate-900/40 border border-white/5">
                <div class="flex items-center gap-2 p-1 bg-white/5 rounded-2xl border border-white/5">
                    <button onclick="filterTab('all')" id="tab-all" class="tab-btn px-6 py-2 rounded-xl text-[10px] font-black uppercase transition text-white bg-gradient-to-r from-emerald-600 to-teal-500 shadow-sm active">All</button>
                    <button onclick="filterTab('best')" id="tab-best" class="tab-btn px-6 py-2 rounded-xl text-[10px] font-black uppercase transition text-slate-400 hover:text-white">🏆 Best</button>
                    <button onclick="filterTab('regular')" id="tab-regular" class="tab-btn px-6 py-2 rounded-xl text-[10px] font-black uppercase transition text-slate-400 hover:text-white">Standard</button>
                </div>
                
                <div class="flex items-center gap-3 flex-1 justify-end max-w-2xl">
                    <div class="relative flex-1 group min-w-[200px]">
                        <input type="text" id="searchInput" oninput="fetchResults()" placeholder="SEARCH VAULT..." class="w-full bg-white/5 border border-white/10 px-6 py-3 rounded-2xl text-[10px] font-bold uppercase text-white outline-none focus:border-emerald-500/50 transition-all shadow-inner">
                        <i class="fas fa-search absolute right-5 top-1/2 -translate-y-1/2 text-slate-500 text-xs"></i>
                    </div>

                    <select id="yearSelect" class="bg-slate-950 border border-white/10 px-4 py-3 rounded-2xl text-[10px] font-black uppercase text-slate-300 outline-none cursor-pointer focus:border-emerald-500/50 shadow-inner" onchange="fetchResults()">
                        <option value="" class="bg-slate-950 text-slate-400 font-bold uppercase">All Years</option>
                        <?php mysqli_data_seek($years_query, 0); while($yr = mysqli_fetch_assoc($years_query)): ?>
                            <option value="<?php echo $yr['year']; ?>" class="bg-slate-950 text-white font-bold uppercase"><?php echo $yr['year']; ?></option>
                        <?php endwhile; ?>
                    </select>

                    <select id="adviserSelect" class="bg-slate-950 border border-white/10 px-4 py-3 rounded-2xl text-[10px] font-black uppercase text-slate-300 outline-none cursor-pointer max-w-[150px] focus:border-emerald-500/50 shadow-inner" onchange="fetchResults()">
                        <option value="" class="bg-slate-950 text-slate-400 font-bold uppercase">All Advisers</option>
                        <?php foreach($registered_advisers as $adv_name): ?>
                            <option value="<?php echo htmlspecialchars($adv_name); ?>" class="bg-slate-950 text-white font-bold uppercase"><?php echo htmlspecialchars(strtoupper($adv_name)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </nav>
        </div>

        <section class="premium-card rounded-[3.5rem] shadow-2xl overflow-hidden">
            <div class="p-4 sm:p-8 lg:p-10 border-b border-white/5 flex flex-col md:flex-row justify-between items-center bg-white/5">
                <div><h3 class="text-lg font-black uppercase text-white tracking-tight">Manuscript Directory</h3><p class="text-[9px] font-bold text-emerald-400 uppercase tracking-widest mt-1">Purged & Protected Capstone Archives</p></div>
            </div>
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left">
                    <thead class="bg-white/5 text-[9px] font-black uppercase tracking-widest text-slate-400 border-b border-white/5">
                        <tr>
                            <th class="px-4 sm:px-10 py-4 sm:py-6">Project Data</th>
                            <th class="px-4 sm:px-10 py-4 sm:py-6 text-center">Adviser</th>
                            <th class="px-4 sm:px-10 py-4 sm:py-6 text-center">Year</th>
                            <th class="px-4 sm:px-10 py-4 sm:py-6 text-center">Classification</th>
                            <th class="px-4 sm:px-10 py-4 sm:py-6 text-right pr-12">Action</th>
                        </tr>
                    </thead>
                    <tbody id="archiveTableBody" class="divide-y divide-white/5">
                    </tbody>
                </table>
            </div>
        </section> 
    </main>

    <div id="viewer-modal" class="fixed inset-0 bg-black/90 backdrop-blur-xl hidden z-[600] items-center justify-center p-4" onclick="if(event.target===this)closeFileViewer()">
        <div class="w-full max-w-5xl max-h-[90vh] rounded-[2rem] overflow-hidden bg-slate-900 border border-white/10 shadow-2xl flex flex-col transform transition-all scale-95 opacity-0" id="viewer-content">
            <div class="flex items-center justify-between px-8 py-4 bg-white/5 border-b border-white/5">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-emerald-500/10 text-emerald-400 rounded-xl flex items-center justify-center"><i class="fas fa-file-alt text-xs"></i></div>
                    <div>
                        <h3 class="text-sm font-black text-white uppercase tracking-tight" id="viewer-title">Document Viewer</h3>
                        <p class="text-[8px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">CAPSTONE ARCHIVE</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <a id="viewer-download-btn-adviser" href="#" download class="w-10 h-10 rounded-xl bg-blue-500/10 text-blue-400 hover:bg-blue-600 hover:text-white transition flex items-center justify-center"><i class="fas fa-download text-xs"></i></a>
                    <button onclick="closeFileViewer()" class="w-10 h-10 rounded-xl bg-white/5 text-slate-400 hover:text-red-400 transition flex items-center justify-center"><i class="fas fa-times"></i></button>
                </div>
            </div>
            <div class="flex-1 bg-slate-950 relative min-h-[70vh]">
                <embed id="viewer-embed-adviser" type="application/pdf" class="w-full h-[75vh] border-0 hidden">
                <iframe id="viewer-iframe-adviser" src="" class="w-full h-[75vh] border-0 hidden" allowfullscreen></iframe>
                <div id="viewer-fallback-adviser" class="hidden absolute inset-0 flex items-center justify-center">
                    <div class="text-center">
                        <div class="w-20 h-20 bg-white/5 rounded-3xl flex items-center justify-center mx-auto mb-6"><i class="fas fa-file text-3xl text-slate-500"></i></div>
                        <p class="text-sm font-black text-slate-400 uppercase tracking-widest">Preview not available</p>
                        <p class="text-[9px] text-slate-600 font-bold uppercase mt-2">Use the download button to view this file</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="view-modal" class="fixed inset-0 bg-black/80 backdrop-blur-xl hidden z-[500] items-center justify-center p-6">
        <div id="view-content" class="bg-gradient-to-b from-slate-900 to-black w-full max-w-2xl rounded-[3rem] border border-white/10 shadow-2xl overflow-hidden transform scale-95 opacity-0 transition-all duration-300">
            <div class="p-8 border-b border-white/5 flex justify-between items-center bg-white/5">
                <div>
                    <span id="modal-cat" class="text-[8px] font-black uppercase px-3 py-1 rounded-full tracking-widest mb-3 inline-block"></span>
                    <h3 class="text-xl font-black uppercase text-white tracking-tight leading-tight pr-6" id="modal-title"></h3>
                </div>
                <button onclick="closeViewModal()" class="w-12 h-12 rounded-2xl bg-white/5 border border-white/5 text-slate-400 hover:text-red-400 transition flex items-center justify-center shrink-0"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-10 space-y-8 max-h-[60vh] overflow-y-auto custom-scrollbar">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="bg-white/5 p-5 rounded-2xl border border-white/5">
                        <p class="text-[8px] font-black text-slate-500 uppercase tracking-widest mb-1.5">Assigned Guide Node</p>
                        <p class="text-xs font-black text-emerald-400 uppercase" id="modal-adviser"></p>
                    </div>
                    <div class="bg-white/5 p-5 rounded-2xl border border-white/5">
                        <p class="text-[8px] font-black text-slate-500 uppercase tracking-widest mb-1.5">Timeline Matrix Deployment</p>
                        <p class="text-xs font-black text-slate-300 uppercase" id="modal-year"></p>
                    </div>
                </div>
                <div class="space-y-3">
                    <h4 class="text-[9px] font-black text-white uppercase tracking-widest">Metadata Abstract Summary Array</h4>
                    <div class="p-6 rounded-2xl bg-black/40 border border-white/5">
                        <p class="text-slate-400 text-xs leading-relaxed text-justify whitespace-pre-line uppercase" id="modal-abstract"></p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="drawer-overlay" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-[300]" onclick="closeSettingsDrawer()"></div>
    <div id="settings-drawer" class="fixed top-0 right-0 h-full w-80 z-[301] shadow-2xl flex flex-col transform translate-x-full transition-transform duration-300">
        <div class="p-8 border-b border-white/5 flex justify-between items-center bg-white/5">
            <div><h2 class="text-lg font-black uppercase text-white leading-none tracking-tight">Settings</h2><p class="text-[9px] font-bold text-emerald-400 uppercase tracking-widest mt-1">Privacy & Control</p></div>
            <button onclick="closeSettingsDrawer()" class="w-10 h-10 rounded-xl bg-white/5 text-slate-400 hover:text-red-400 transition flex items-center justify-center"><i class="fas fa-times"></i></button>
        </div>
        <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4">
            
            <div class="bg-white/5 rounded-[1.5rem] border border-white/5 overflow-hidden">
                <button onclick="toggleSecurityMenu()" class="w-full flex items-center justify-between p-5 hover:bg-white/5 transition group text-left">
                    <div class="flex items-center gap-4">
                        <div class="w-10 h-10 rounded-xl bg-black/40 text-emerald-400 flex items-center justify-center shadow-sm group-hover:bg-emerald-600 group-hover:text-white transition-all"><i class="fas fa-shield-alt"></i></div>
                        <div><p class="text-[11px] font-black uppercase text-slate-200 leading-none">Settings & Privacy</p><p class="text-[9px] font-bold text-slate-400 uppercase mt-1">Protection</p></div>
                    </div>
                    <i id="security-chevron" class="fas fa-chevron-right text-slate-500 text-xs transition-transform duration-300"></i>
                </button>
                <div id="security-submenu" class="max-h-0 overflow-hidden transition-all duration-300 px-5 space-y-1">
                    <button onclick="openLoginsModal()" class="w-full text-left py-3 px-4 rounded-xl text-[10px] font-black uppercase text-slate-400 hover:bg-white/5 hover:text-emerald-400 transition flex items-center gap-3"><i class="fas fa-history text-[8px]"></i> Login Activity</button>
                    <button onclick="openPasswordModal()" class="w-full text-left py-3 px-4 rounded-xl text-[10px] font-black uppercase text-slate-400 hover:bg-white/5 hover:text-emerald-400 transition flex items-center gap-3"><i class="fas fa-key text-[8px]"></i> Change Password</button>
                </div>
            </div>

            <button onclick="openProfileModal()" class="w-full flex items-center justify-between p-5 rounded-[1.5rem] bg-white/5 border border-white/5 hover:bg-emerald-950/20 transition group text-left">
                <div class="flex items-center gap-4">
                    <div class="w-10 h-10 rounded-xl bg-black/40 text-emerald-400 flex items-center justify-center shadow-sm group-hover:bg-emerald-600 group-hover:text-white transition-all"><i class="fas fa-user-circle"></i></div>
                    <div><p class="text-[11px] font-black uppercase text-slate-200 leading-none">Profile & Details</p><p class="text-[9px] font-bold text-slate-400 uppercase mt-1">Master Information</p></div>
                </div>
                <i class="fas fa-chevron-right text-slate-500 text-xs"></i>
            </button>
        </div>
    </div>

    <div id="profile-modal" class="fixed inset-0 bg-black/80 backdrop-blur-xl hidden z-[500] items-center justify-center p-6">
        <div id="profile-content" class="bg-gradient-to-b from-slate-900 to-black w-full max-w-md rounded-[3rem] border border-white/10 shadow-2xl overflow-hidden transform transition-all scale-95 opacity-0">
            <div class="h-32 bg-emerald-600/20 relative"><button onclick="closeProfileModal()" class="absolute top-6 right-6 w-8 h-8 rounded-full bg-white/10 text-white hover:bg-white/20 transition"><i class="fas fa-times text-xs"></i></button></div>
            <div class="px-8 pb-10 -mt-12 relative text-center">
                <div class="w-24 h-24 bg-slate-950 rounded-[2rem] border-4 border-slate-900 shadow-xl mx-auto flex items-center justify-center text-3xl text-emerald-400 mb-4"><i class="fas fa-user-tie"></i></div>
                <h3 class="text-xl font-black text-white uppercase tracking-tight"><?php echo htmlspecialchars($adviser_name); ?></h3>
                <p class="text-[9px] font-black text-emerald-400 uppercase tracking-widest mb-8">Adviser Node</p>
                <div class="space-y-3 text-left">
                    <div class="p-5 rounded-3xl bg-white/5 border border-white/5 flex items-center justify-between"><div><p class="text-[8px] font-black text-slate-500 uppercase tracking-widest mb-1">Identity</p><p class="text-sm font-bold text-slate-300">@<?php echo htmlspecialchars(str_replace(' ', '_', strtolower($adviser_name))); ?></p></div><i class="fas fa-id-card text-slate-700"></i></div>
                    <div class="p-5 rounded-3xl bg-white/5 border border-white/5 flex items-center justify-between"><div><p class="text-[8px] font-black text-slate-500 uppercase tracking-widest mb-1">Primary Portal Email Address</p><p class="text-sm font-bold text-slate-300"><?php echo htmlspecialchars($adviser_email); ?></p></div><i class="fas fa-envelope text-slate-700"></i></div>
                </div>
            </div>
        </div>
    </div>

    <div id="password-modal" class="fixed inset-0 bg-black/80 backdrop-blur-xl hidden z-[500] items-center justify-center p-6">
        <div id="password-content" class="bg-gradient-to-b from-slate-900 to-black w-full max-w-md rounded-[2.5rem] border border-white/10 shadow-2xl overflow-hidden transform transition-all scale-95 opacity-0">
            <div class="p-8 border-b border-white/5 bg-white/5 flex justify-between items-center"><h3 class="text-lg font-black uppercase text-white tracking-tight leading-none">Security Gate</h3><button onclick="closePasswordModal()" class="text-slate-400 hover:text-red-400 transition-all"><i class="fas fa-times"></i></button></div>
            <form id="changePasswordForm" class="p-8 space-y-5">
                <div class="space-y-2"><label class="text-[9px] font-black uppercase text-slate-400 ml-2 tracking-widest">Current Password</label><div class="relative"><input type="password" id="curr_pass" name="current_password" required placeholder="••••••••" class="w-full px-6 py-4 bg-black/40 border-2 border-white/5 text-white rounded-2xl outline-none focus:border-emerald-500 transition font-bold text-sm pr-12"><button type="button" onclick="togglePass('curr_pass', this)" class="absolute right-5 top-1/2 -translate-y-1/2 text-slate-500 hover:text-emerald-400 transition"><i class="fas fa-eye"></i></button></div></div>
                <div class="space-y-2"><label class="text-[9px] font-black uppercase text-slate-400 ml-2 tracking-widest">New Password</label><div class="relative"><input type="password" id="new_pass" name="new_password" required placeholder="••••••••" class="w-full px-6 py-4 bg-black/40 border-2 border-white/5 text-white rounded-2xl outline-none focus:border-emerald-500 transition font-bold text-sm pr-12"><button type="button" onclick="togglePass('new_pass', this)" class="absolute right-5 top-1/2 -translate-y-1/2 text-slate-500 hover:text-emerald-400 transition"><i class="fas fa-eye"></i></button></div></div>
                <div class="space-y-2"><label class="text-[9px] font-black uppercase text-slate-400 ml-2 tracking-widest">Confirm New Password</label><div class="relative"><input type="password" id="conf_pass" name="confirm_password" required placeholder="••••••••" class="w-full px-6 py-4 bg-black/40 border-2 border-white/5 text-white rounded-2xl outline-none focus:border-emerald-500 transition font-bold text-sm pr-12"><button type="button" onclick="togglePass('conf_pass', this)" class="absolute right-5 top-1/2 -translate-y-1/2 text-slate-300 hover:text-emerald-400 transition"><i class="fas fa-eye"></i></button></div><p id="password-error" class="hidden text-[9px] font-black text-rose-500 uppercase ml-2 mt-1 tracking-widest"></p></div>
                <button type="submit" id="passSubmitBtn" class="w-full py-4 bg-gradient-to-r from-emerald-600 to-teal-500 text-white rounded-2xl text-[10px] font-black uppercase tracking-widest shadow-xl hover:brightness-110 transition-all active:scale-95">Authorize Change</button>
            </form>
        </div>
    </div>

    <div id="logins-modal" class="fixed inset-0 bg-black/80 backdrop-blur-xl hidden z-[500] items-center justify-center p-6">
        <div id="logins-content" class="bg-gradient-to-b from-slate-900 to-black w-full max-w-md rounded-[2.5rem] border border-white/10 shadow-2xl transform scale-95 opacity-0 overflow-hidden">
            <div class="p-8 border-b bg-white/5 border-white/5 flex justify-between items-center text-white font-black uppercase"><h3>Login Activity</h3><button onclick="closeLoginsModal()" class="text-slate-400 hover:text-red-400 transition">X</button></div>
            <div class="p-8 space-y-4 max-h-[400px] overflow-y-auto custom-scrollbar">
                <?php if($logins_q && mysqli_num_rows($logins_q) > 0): mysqli_data_seek($logins_q, 0); while($log = mysqli_fetch_assoc($logins_q)): ?>
                    <div class="p-4 bg-white/5 border border-white/5 rounded-2xl flex items-center gap-3">
                        <div class="w-8 h-8 rounded-full bg-blue-500/10 text-blue-400 flex items-center justify-center"><i class="fas fa-sign-in-alt text-xs"></i></div>
                        <span class="text-[10px] font-bold text-slate-300"><?php echo date('M d, Y | g:i A', strtotime($log['login_time'])); ?></span>
                    </div>
                <?php endwhile; else: ?>
                    <p class="text-center text-[10px] text-slate-500 font-bold uppercase italic py-4">No logged interaction loops found</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        const searchInput = document.getElementById('searchInput');
        const yearSelect = document.getElementById('yearSelect');
        const adviserSelect = document.getElementById('adviserSelect');
        const tableBody = document.getElementById('archiveTableBody');
        let currentTab = 'all';

        function fetchResults() {
            const search = searchInput.value;
            const year = yearSelect.value;
            const adviser = adviserSelect.value;
            
            const urlParams = new URLSearchParams(window.location.search);
            const highlight = urlParams.get('highlight') || '0';

            fetch(`archive_view.php?ajax_search=1&search=${encodeURIComponent(search)}&year=${year}&adviser=${encodeURIComponent(adviser)}&tab=${currentTab}&highlight=${highlight}`)
            .then(res => res.text())
            .then(html => {
                tableBody.innerHTML = html;
                if(highlight !== '0') {
                    const row = document.getElementById('row-' + highlight);
                    if(row) {
                        row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                }
            })
            .catch(err => console.error("Error fetching repository:", err));
        }

        function filterTab(tab) {
            currentTab = tab;
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.className = "tab-btn px-6 py-2 rounded-xl text-[10px] font-black uppercase transition text-slate-400 hover:text-white";
            });
            const activeBtn = document.getElementById('tab-' + tab);
            activeBtn.className = "tab-btn px-6 py-2 rounded-xl text-[10px] font-black uppercase transition text-white bg-gradient-to-r from-emerald-600 to-teal-500 shadow-sm active";
            fetchResults();
        }

        window.onload = fetchResults;

        function openFileViewer(fileUrl, title, ext) {
            const modal = document.getElementById('viewer-modal');
            const content = document.getElementById('viewer-content');
            const embed = document.getElementById('viewer-embed-adviser');
            const iframe = document.getElementById('viewer-iframe-adviser');
            const fallback = document.getElementById('viewer-fallback-adviser');
            const downloadBtn = document.getElementById('viewer-download-btn-adviser');

            document.getElementById('viewer-title').innerText = title || 'Document Viewer';
            downloadBtn.href = fileUrl;

            embed.classList.add('hidden');
            embed.src = '';
            iframe.classList.add('hidden');
            iframe.src = '';
            fallback.classList.add('hidden');

            modal.classList.remove('hidden');
            modal.classList.add('flex');
            setTimeout(() => {
                content.classList.remove('scale-95', 'opacity-0');
                content.classList.add('scale-100', 'opacity-100');

                if (ext === 'pdf') {
                    embed.type = 'application/pdf';
                    embed.src = fileUrl;
                    embed.classList.remove('hidden');
                } else if (['jpg', 'jpeg', 'png', 'gif'].includes(ext)) {
                    iframe.src = fileUrl;
                    iframe.classList.remove('hidden');
                } else if (['txt', 'html', 'htm'].includes(ext)) {
                    iframe.src = fileUrl;
                    iframe.classList.remove('hidden');
                } else {
                    fallback.classList.remove('hidden');
                }
            }, 200);
        }

        function closeFileViewer() {
            const modal = document.getElementById('viewer-modal');
            const content = document.getElementById('viewer-content');
            const embed = document.getElementById('viewer-embed-adviser');
            const iframe = document.getElementById('viewer-iframe-adviser');
            content.classList.add('scale-95', 'opacity-0');
            setTimeout(() => {
                modal.classList.replace('flex', 'hidden');
                embed.src = '';
                iframe.src = '';
            }, 200);
        }

        function viewCapstone(data) {
            document.getElementById('modal-title').innerText = data.title;
            document.getElementById('modal-adviser').innerText = data.adviser || 'None Assigned';
            document.getElementById('modal-year').innerText = data.year;
            document.getElementById('modal-abstract').innerText = data.abstract || 'No abstract content registered within metadata entry.';
            
            const catBadge = document.getElementById('modal-cat');
            catBadge.innerText = data.category === 'best' ? "Best Capstone Award" : "Standard Research Node";
            catBadge.className = data.category === 'best' 
                ? "bg-amber-500/10 text-amber-400 border border-amber-500/20 text-[8px] font-black uppercase px-3 py-1 rounded-full mb-3 inline-block tracking-widest" 
                : "bg-blue-500/10 text-blue-400 border border-white/5 text-[8px] font-black uppercase px-3 py-1 rounded-full mb-3 inline-block tracking-widest";

            const modal = document.getElementById('view-modal');
            const content = document.getElementById('view-content');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            setTimeout(() => {
                content.classList.remove('scale-95', 'opacity-0');
                content.classList.add('scale-100', 'opacity-100');
            }, 10);
        }

        function closeViewModal() {
            const content = document.getElementById('view-content');
            content.classList.replace('scale-100', 'scale-95');
            content.classList.replace('opacity-100', 'opacity-0');
            setTimeout(() => { document.getElementById('view-modal').classList.replace('flex', 'hidden'); }, 200);
        }

        function handleNotifClick() {
            if(document.getElementById('settings-popover')) document.getElementById('settings-popover').classList.add('hidden');
            document.getElementById('notif-popover').classList.toggle('hidden');
            document.getElementById('settings-popover').classList.add('hidden');
            
            const badge = document.getElementById('notif-badge');
            if (badge) {
                badge.style.display = 'none';
                fetch('archive_view.php?action=clear_adviser_notifications')
                .then(res => res.json())
                .then(data => { console.log("Database alignment synced successfully."); })
                .catch(err => console.error("Notification synchronization aborted:", err));
            }
        }

        function toggleSettingsDropdown() {
            if(document.getElementById('notif-dropdown')) document.getElementById('notif-dropdown').classList.add('hidden'); 
            document.getElementById('settings-popover').classList.toggle('hidden'); 
            document.getElementById('notif-popover').classList.add('hidden');
        }

        function openSettingsDrawer() { 
            document.getElementById('settings-popover').classList.add('hidden'); 
            document.getElementById('drawer-overlay').classList.remove('hidden'); 
            document.getElementById('settings-drawer').classList.add('open'); 
            document.getElementById('settings-drawer').classList.remove('translate-x-full'); 
        }
        
        function closeSettingsDrawer() { 
            document.getElementById('drawer-overlay').classList.add('hidden'); 
            document.getElementById('settings-drawer').classList.add('translate-x-full'); 
            document.getElementById('settings-drawer').classList.remove('open'); 
        }

        function toggleSecurityMenu() {
            const sub = document.getElementById('security-submenu');
            const chev = document.getElementById('security-chevron');
            if (sub.style.maxHeight === "0px" || sub.style.maxHeight === "") {
                sub.style.maxHeight = "400px";
                chev.classList.add('rotate-90');
            } else {
                sub.style.maxHeight = "0px";
                chev.classList.remove('rotate-90');
            }
        }

        function animateIn(id, contentId) { 
            const m = document.getElementById(id); 
            const c = document.getElementById(contentId); 
            m.classList.remove('hidden'); 
            m.classList.add('flex'); 
            setTimeout(() => { c.classList.remove('scale-95', 'opacity-0'); c.classList.add('scale-100', 'opacity-100'); }, 10); 
        }
        function openLoginsModal() { animateIn('logins-modal', 'logins-content'); }
        function closeLoginsModal() { document.getElementById('logins-modal').classList.replace('flex', 'hidden'); }
        function openPasswordModal() { animateIn('password-modal', 'password-content'); }
        function closePasswordModal() { document.getElementById('password-modal').classList.replace('flex', 'hidden'); }
        function openProfileModal() { animateIn('profile-modal', 'profile-content'); }
        function closeProfileModal() { document.getElementById('profile-modal').classList.replace('flex', 'hidden'); }

        function togglePass(id, btn) { 
            const input = document.getElementById(id); 
            const icon = btn.querySelector('i'); 
            if (input.type === "password") { input.type = "text"; icon.classList.replace('fa-eye', 'fa-eye-slash'); } 
            else { input.type = "password"; icon.classList.replace('fa-eye-slash', 'fa-eye'); } 
        }

        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('open');
            document.getElementById('sidebar-backdrop').classList.toggle('open');
        }

        const passForm = document.getElementById('changePasswordForm');
        const passError = document.getElementById('password-error');
        if (passForm) {
            passForm.onsubmit = function(e) {
                e.preventDefault();
                const newP = document.getElementById('new_pass').value;
                const confP = document.getElementById('conf_pass').value;
                if(newP !== confP) { passError.innerText = "New passwords do not match!"; passError.classList.remove('hidden'); return; }
                
                const formData = new FormData(this);
                fetch('../backend/update_adviser_password.php', { method: 'POST', body: formData })
                .then(res => res.text()).then(data => {
                    const response = data.trim();
                    if(response === 'success') { 
                        closePasswordModal(); 
                        showToast("Password successfully changed", "success"); 
                        passForm.reset(); 
                        passError.classList.add('hidden'); 
                    } else if(response === 'incorrect_current') { 
                        passError.innerText = "Current password you entered is incorrect"; 
                        passError.classList.remove('hidden'); 
                    } else { 
                        passError.innerText = response; 
                        passError.classList.remove('hidden'); 
                    }
                });
            };
        }

        function showToast(msg, type = 'success') {
            const toast = document.getElementById('toast-container');
            const card = toast.querySelector('div');
            const iconBg = toast.querySelector('.rounded-full');
            const icon = toast.querySelector('i');
            
            document.getElementById('toast-message').innerText = msg;
            
            if (type === 'error') {
                card.className = "bg-slate-950 text-white px-8 py-4 rounded-[2rem] shadow-2xl flex items-center gap-4 border border-rose-500/20";
                iconBg.className = "w-8 h-8 rounded-full bg-rose-500 flex items-center justify-center";
                icon.className = "fas fa-exclamation-triangle text-white text-xs";
            } else {
                card.className = "bg-slate-950 text-white px-8 py-4 rounded-[2rem] shadow-2xl flex items-center gap-4 border border-emerald-500/20";
                iconBg.className = "w-8 h-8 rounded-full bg-emerald-500 flex items-center justify-center";
                icon.className = "fas fa-check text-white text-xs";
            }
            
            toast.classList.remove('-translate-y-20', 'opacity-0'); toast.classList.add('translate-y-0', 'opacity-100');
            setTimeout(() => { toast.classList.add('-translate-y-20', 'opacity-0'); toast.classList.remove('translate-y-0', 'opacity-100'); }, 3000);
        }

        window.onclick = function(e) {
            if (e.target.closest('#archiveTableBody a')) return;
            if (!e.target.closest('.nav-icon-container') && !e.target.closest('#settings-drawer') && !e.target.closest('#notif-popover') && !e.target.closest('#view-content')) {
                document.getElementById('settings-popover').classList.add('hidden');
                document.getElementById('notif-popover').classList.add('hidden');
            }
        }
    </script>
<style>
@keyframes globalHighlightFade {
    0% { background-color: rgba(59, 130, 246, 0.2) !important; box-shadow: inset 0 0 0 2px #3b82f6 !important; border-radius: inherit; }
    100% { background-color: transparent; box-shadow: inset 0 0 0 0px transparent; }
}
.global-highlight-row { animation: globalHighlightFade 3s ease-in-out forwards !important; }
</style>
<script>
document.addEventListener("DOMContentLoaded", function() {
    const urlParams = new URLSearchParams(window.location.search);
    const highlightId = urlParams.get('highlight');
    if (highlightId) {
        const el = document.getElementById('row-' + highlightId);
        if (el) {
            setTimeout(() => {
                el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                el.classList.add('global-highlight-row');
            }, 100);
        }
    }
});
</script>
<?php include('chat_widget.php'); ?>
</body>
</html>