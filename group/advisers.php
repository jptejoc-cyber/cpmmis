<?php
// --- ENFORCE SECURE PERSISTENT LOGIN SESSION LOOP (30 DAYS Lifespan) ---
if (session_status() === PHP_SESSION_NONE) { 
    $lifespan = 30 * 24 * 60 * 60; // 30 Days in seconds
    ini_set('session.cookie_lifetime', $lifespan);
    ini_set('session.gc_maxlifetime', $lifespan);
    session_set_cookie_params($lifespan, '/');
    session_start(); 
}

include('../backend/db_config.php');

// Security Gate - Verifies alignment to the student group role array mapping
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'group') {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$current_page = basename($_SERVER['PHP_SELF']);

// --- INLINE NOTIFICATION UPDATER STATE TRIGGER FOR GROUP SIDE DIRECTORY ---
if (isset($_GET['action']) && $_GET['action'] === 'clear_student_notifications') {
    header('Content-Type: application/json');
    mysqli_query($conn, "UPDATE notifications SET is_read = 1 WHERE user_id = '$user_id' AND user_role = 'group' AND is_read = 0");
    // Also clear general adviser broadcast rows read state triggers
    mysqli_query($conn, "UPDATE notifications SET is_read = 1 WHERE user_role = 'group' AND message LIKE '%registered%' AND is_read = 0");
    echo json_encode(['status' => 'success']);
    exit();
}

// Fetch primary group information (For header greeting & modal placeholder lock)
$group_query = mysqli_query($conn, "SELECT g.*, a.full_name as adviser_name, a.email as adviser_email FROM `group` g LEFT JOIN adviser a ON g.adviser_id = a.id WHERE g.id = '$user_id' LIMIT 1");
$group_data = mysqli_fetch_assoc($group_query);

$group_name = $group_data['username'] ?? 'Research Group';
$project_title = $group_data['project_title'] ?? 'Untitled Capstone Project';
$group_email = $group_data['leader_email'] ?? 'No email registered';

// Activity Logs (For the Login Activity modal)
$logins_q = mysqli_query($conn, "SELECT * FROM login_logs WHERE user_id = '$user_id' AND role = 'group' ORDER BY login_time DESC LIMIT 5");

// --- FIXED: BASKLINE UNREAD COUNTER TRACKING WITH PURGE EXCLUSION NODE MATRIX ---
$unread_q = mysqli_query($conn, "SELECT COUNT(*) as unread FROM notifications 
    WHERE is_read = 0 
      AND (
          (user_id = '$user_id' AND user_role = 'group') 
          OR (
              user_role = 'group' 
              AND message LIKE '%registered%' 
              AND message LIKE '%adviser%'
              AND SUBSTRING_INDEX(message, ': ', -1) IN (SELECT full_name FROM adviser)
          )
      )");
$unread_count = mysqli_fetch_assoc($unread_q)['unread'] ?? 0;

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

/** * ADVISER ENGINE QUERY: 
 * 1. handled_count: Counts groups officially assigned to this adviser.
 * 2. request_status: Fetches the status of the request sent by the CURRENT logged-in group.
 */
$global_pending_q = mysqli_query($conn, "SELECT id FROM adviser_requests WHERE group_id = '$user_id' AND status = 'pending' LIMIT 1");
$has_global_pending = mysqli_num_rows($global_pending_q) > 0;

$query = "SELECT a.id, a.full_name, a.email, 
          (SELECT COUNT(*) FROM `group` g WHERE g.adviser_id = a.id) as handled_count,
          (SELECT status FROM adviser_requests r WHERE r.adviser_id = a.id AND r.group_id = '$user_id' ORDER BY created_at DESC LIMIT 1) as request_status,
          (SELECT message FROM adviser_requests r WHERE r.adviser_id = a.id AND r.group_id = '$user_id' AND status = 'declined' ORDER BY created_at DESC LIMIT 1) as decline_reason
          FROM adviser a 
          ORDER BY a.full_name ASC";

$advisers_res = mysqli_query($conn, $query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Faculty Adviser Directory | CPMMIS</title>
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
        .col-header { font-size: 10px; font-weight: 900; letter-spacing: 0.15em; color: #64748b; text-transform: uppercase; padding: 1.25rem 1.5rem; }
        .request-btn { padding: 0.75rem 1.5rem; border-radius: 1.25rem; font-size: 10px; font-weight: 900; text-transform: uppercase; letter-spacing: 0.05em; transition: all 0.3s ease; }
        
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
            <a href="group_dashboard.php" class="sidebar-link">
                <i class="fas fa-th-large w-5 text-center text-sm"></i>
                <span class="sidebar-text">Dashboard</span>
            </a>
            <a href="archive_view.php" class="sidebar-link">
                <i class="fas fa-archive w-5 text-center text-sm"></i>
                <span class="sidebar-text">Capstone Archive</span>
            </a>
            <a href="advisers.php" class="sidebar-link active">
                <i class="fas fa-user-tie w-5 text-center text-sm"></i>
                <span class="sidebar-text">Adviser</span>
            </a>
            <a href="submissions.php" class="sidebar-link">
                <i class="fas fa-file-upload w-5 text-center text-sm"></i>
                <span class="sidebar-text">Tasks & Submissions</span>
            </a>
            <a href="meetings.php" class="sidebar-link">
                <i class="fas fa-handshake w-5 text-center text-sm"></i>
                <span class="sidebar-text">Consultation</span>
            </a>
        </nav>
    </aside>

    <main class="flex-1 ml-0 md:ml-24 p-6 sm:p-8 lg:p-12 space-y-6 sm:space-y-10">
        
        <nav class="premium-card rounded-[2.5rem] px-4 sm:px-8 py-4 flex flex-wrap justify-between items-center gap-2 shadow-2xl relative z-[100]">
            <div class="min-w-0 flex-1">
                <p class="text-[10px] font-black text-emerald-400 uppercase tracking-[0.2em] mb-1">Mentorship Directory Hub</p>
                <h2 class="text-lg sm:text-xl font-black text-white uppercase tracking-tight truncate">Faculty Advisers</h2>
            </div>
            
            <div class="flex items-center gap-3 relative z-[250] shrink-0">
                    <div class="relative nav-icon-container">
                        <button onclick="handleNotifClick()" data-tip="Notifications" class="icon-tooltip w-12 h-12 rounded-2xl bg-white/5 border border-white/5 flex items-center justify-center hover:bg-white/10 transition relative shadow-sm">
                            <i class="fas fa-bell text-emerald-400"></i>
                            <?php if($unread_count > 0): ?><span id="notif-badge" class="absolute -top-1 -right-1 w-5 h-5 bg-red-500 text-white text-[9px] font-black rounded-full border-4 border-slate-950 flex items-center justify-center"><?php echo $unread_count; ?></span><?php endif; ?>
                        </button>
                        <div id="notif-popover" class="hidden absolute right-0 mt-3 w-80 bg-slate-900/95 backdrop-blur-2xl rounded-[2.2rem] shadow-2xl border border-white/5 z-[300] overflow-hidden animate-scale-in">
                            <div class="p-6 bg-white/5 border-b border-white/5 flex justify-between items-center"><h4 class="text-[10px] font-black uppercase text-white tracking-widest leading-none">Notifications</h4></div>
                            <div class="max-h-80 overflow-y-auto p-4 space-y-3 custom-scrollbar">
                                <?php 
                                // --- FIXED: RECOVERY ENGINE QUERY EXCLUDES DELETED ADVISER ACCOUNT LOGS DYNAMICALLY ---
                                $notif_list_query = "
                                    SELECT * FROM notifications 
                                    WHERE (user_id = '$user_id' AND user_role = 'group') 
                                       OR (
                                           user_role = 'group' 
                                           AND message LIKE '%registered%' 
                                           AND message LIKE '%adviser%'
                                           AND SUBSTRING_INDEX(message, ': ', -1) IN (SELECT full_name FROM adviser)
                                       ) 
                                    ORDER BY id DESC LIMIT 10";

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
                                    if ($n['is_read'] == 1) {
                                        $msg = preg_replace('/^New /i', '', $msg);
                                    }
                                        $time_display = getRelativeTime($n['created_at']);
                                        $is_unread = $n['is_read'] == 0;
                                        $target_url = "submissions.php";
                                        $is_archive_alert = false;
                                        $status_badge = '';
                                        
                                        $color = 'blue';
                                        $action_label = "System Message";
                                        $icon_markup = '<i class="fas fa-envelope-open-text"></i>';
                                        
                                        if (stripos($n['message'], 'registered') !== false && stripos($n['message'], 'adviser') !== false) {
                                            $action_label = "Adviser Registered";
                                            $icon_markup = '<i class="fas fa-user-tie"></i>';
                                            $color = 'emerald';
                                            $status_badge = '<span class="text-[7px] font-black text-emerald-400 uppercase tracking-tight bg-emerald-500/10 px-2 py-0.5 rounded-md">APPROVED</span>';
                                            $target_url = "advisers.php";
                                        } elseif (stripos($n['message'], 'Urgent') !== false) {
                                            $action_label = "System Alert";
                                            $icon_markup = '<i class="fas fa-exclamation-triangle"></i>';
                                            $color = 'rose';
                                            $target_url = "submissions.php";
                                        } elseif (stripos($n['message'], 'New Task') !== false) {
                                            $action_label = "Submission Status";
                                            $icon_markup = '<i class="fas fa-clipboard-list"></i>';
                                            $color = 'sky';
                                            $target_url = "submissions.php";
                                        } elseif (stripos($n['message'], 'submission') !== false || stripos($n['message'], 'submitted') !== false || stripos($n['message'], 'chapter') !== false) {
                                            $action_label = "Submission Status";
                                            $icon_markup = '<i class="fas fa-file-upload"></i>';
                                            $color = 'indigo';
                                            $target_url = "submissions.php";
                                        } elseif (stripos($n['message'], 'meeting') !== false || stripos($n['message'], 'consultation') !== false) {
                                            $action_label = "Meeting Request";
                                            $icon_markup = '<i class="fas fa-handshake"></i>';
                                            $color = 'purple';
                                            $target_url = "submissions.php"; 
                                        } elseif (stripos($n['message'], 'adviser') !== false || stripos($n['message'], 'assigned') !== false) {
                                            $action_label = "Adviser Update";
                                            $icon_markup = '<i class="fas fa-user-tie"></i>';
                                            $color = 'sky';
                                            $target_url = "advisers.php";
                                        } elseif (stripos($n['message'], 'archived') !== false || stripos($n['message'], 'archive') !== false) {
                                            $action_label = "Capstone Archive";
                                            $icon_markup = '<i class="fas fa-archive"></i>';
                                            $color = 'teal';
                                            $target_url = "archive_view.php";
                                            $is_archive_alert = true;
                                        }

                                        $themes = [
                                            'blue' => ['text-blue-400', 'group-hover/item:text-blue-300', 'border-blue-500/30', 'bg-blue-500/5', 'bg-blue-500', 'bg-blue-500/10 text-blue-400'],
                                            'emerald' => ['text-emerald-400', 'group-hover/item:text-emerald-300', 'border-emerald-500/30', 'bg-emerald-500/5', 'bg-emerald-500', 'bg-emerald-500/10 text-emerald-400'],
                                            'rose' => ['text-rose-400', 'group-hover/item:text-rose-300', 'border-rose-500/30', 'bg-rose-500/5', 'bg-rose-500', 'bg-rose-500/10 text-rose-400'],
                                            'indigo' => ['text-indigo-400', 'group-hover/item:text-indigo-300', 'border-indigo-500/30', 'bg-indigo-500/5', 'bg-indigo-500', 'bg-indigo-500/10 text-indigo-400'],
                                            'purple' => ['text-purple-400', 'group-hover/item:text-purple-300', 'border-purple-500/30', 'bg-purple-500/5', 'bg-purple-500', 'bg-purple-500/10 text-purple-400'],
                                            'sky' => ['text-sky-400', 'group-hover/item:text-sky-300', 'border-sky-500/30', 'bg-sky-500/5', 'bg-sky-500', 'bg-sky-500/10 text-sky-400'],
                                            'teal' => ['text-teal-400', 'group-hover/item:text-teal-300', 'border-teal-500/30', 'bg-teal-500/5', 'bg-teal-500', 'bg-teal-500/10 text-teal-400']
                                        ];
                                        list($un_title, $un_hover, $un_border, $un_bg, $un_badge, $icon_theme) = $themes[$color];


                                        if ($is_archive_alert) {
                                            $status_badge = '';
                                        } elseif ($status_badge === '') {
                                            if (stripos($n['message'], 'approved') !== false || stripos($n['message'], 'verified') !== false || stripos($n['message'], 'accepted') !== false) {
                                                $status_badge = '<span class="text-[7px] font-black text-emerald-400 uppercase tracking-tight bg-emerald-500/10 px-2 py-0.5 rounded-md">Approved</span>';
                                            } elseif (stripos($n['message'], 'declined') !== false || stripos($n['message'], 'rejected') !== false || stripos($n['message'], 'returned') !== false) {
                                                $status_badge = '<span class="text-[7px] font-black text-rose-400 uppercase tracking-tight bg-rose-500/10 px-2 py-0.5 rounded-md">Declined</span>';
                                            } else {
                                                if(empty($status_badge) && stripos($n['message'], 'deadline') === false && stripos($n['message'], 'task') === false && stripos($n['message'], 'urgent') === false && stripos($n['message'], 'chapter') === false) {
                                                    $status_badge = '<span class="text-[7px] font-black text-amber-400 uppercase tracking-tight bg-amber-500/10 px-2 py-0.5 rounded-md">Pending</span>';
                                                }
                                            }
                                        }
                                ?>
                                        <a href="<?php echo $target_url; ?>" class="p-3 rounded-2xl bg-white/5 border <?php echo $is_unread ? "$un_border $un_bg" : 'border-white/5'; ?> flex items-center gap-4 hover:bg-white/10 block transition-all group/item">
                                            <div class="w-8 h-8 rounded-full flex items-center justify-center text-[10px] shrink-0 <?php echo $icon_theme; ?> transition-all shadow-sm"><?php echo $icon_markup; ?></div>
                                            <div class="flex-1 text-left min-w-0">
                                                <div class="flex justify-between items-center w-full gap-2 mb-0.5">
                                                    <p class="text-[10px] font-black <?php echo $is_unread ? "$un_title $un_hover" : 'text-slate-300 group-hover/item:text-white'; ?> uppercase tracking-tight transition-colors truncate"><?php echo $action_label; ?></p>
                                                    <div class="shrink-0 flex gap-2 items-center">
                                                        <?php if(!$is_archive_alert && !empty($status_badge)): ?><?php echo $status_badge; ?><?php endif; ?>
                                                        <?php if($is_unread): ?><span class="text-[7px] font-black text-white uppercase tracking-tight <?php echo $un_badge; ?> px-1.5 py-0.5 rounded-md animate-pulse shadow-md">NEW</span><?php endif; ?>
                                                    </div>
                                                </div>
                                                <p class="text-[9px] font-bold text-slate-400 mt-0.5 uppercase line-clamp-2"><?php echo preg_replace('/^(NEW )/i', '<span class="text-emerald-400">$1</span>', htmlspecialchars($msg)); ?></p>
                                                <p class="text-[7px] text-slate-500 uppercase font-black mt-1.5 tracking-wider"><?php echo $time_display; ?></p>
                                            </div>
                                        </a>
                                <?php endforeach; endif; endforeach; else: ?><p class="text-center py-10 text-slate-500 text-[10px] font-bold uppercase italic">No tracking entries</p><?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="relative nav-icon-container">
                        <button onclick="toggleSettingsDropdown()" data-tip="Settings" class="icon-tooltip w-12 h-12 rounded-2xl bg-white/5 border border-white/5 flex items-center justify-center hover:bg-white/10 transition relative shadow-sm"><i class="fas fa-cog text-emerald-400"></i></button>
                        <div id="settings-popover" class="hidden absolute right-0 mt-3 w-64 bg-slate-900/95 backdrop-blur-2xl rounded-[2rem] shadow-2xl border border-white/5 z-[300] overflow-hidden animate-scale-in">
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
        <section class="premium-card rounded-[3.5rem] p-4 border border-white/5 shadow-2xl overflow-hidden">
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-white/5">
                            <th class="col-header">Faculty Name</th>
                            <th class="col-header">Registered Email</th>
                            <th class="col-header text-center">Handled Groups</th>
                            <th class="col-header text-center">Request Status</th>
                            <th class="col-header text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.02]">
                        <?php if(mysqli_num_rows($advisers_res) > 0): while($row = mysqli_fetch_assoc($advisers_res)): ?>
                            <tr class="hover:bg-white/[0.02] transition-all">
                                <td class="py-6 px-6">
                                    <div class="flex items-center gap-4">
                                        <div class="w-10 h-10 rounded-xl bg-white/5 border border-white/5 text-emerald-400 flex items-center justify-center"><i class="fas fa-user text-xs"></i></div>
                                        <span class="font-black text-white uppercase text-sm tracking-tight"><?php echo htmlspecialchars($row['full_name']); ?></span>
                                    </div>
                                </td>
                                <td class="py-6 px-6 text-[11px] font-bold text-slate-400 uppercase tracking-wide"><?php echo htmlspecialchars($row['email']); ?></td>
                                
                                <td class="py-6 px-6 text-center">
                                    <span class="px-4 py-1.5 bg-white/5 text-slate-300 text-[10px] font-black rounded-lg border border-white/5 tracking-wider">
                                        <?php echo $row['handled_count']; ?> / 4
                                    </span>
                                </td>

                                <td class="py-6 px-6 text-center">
                                    <?php if(!$row['request_status']): ?>
                                        <span class="text-[9px] font-black text-slate-600 uppercase tracking-widest italic">No Request</span>
                                    <?php elseif($row['request_status'] == 'pending'): ?>
                                        <span class="px-3 py-1 bg-amber-500/10 text-amber-400 text-[8px] font-black uppercase rounded-md border border-amber-500/20 animate-pulse tracking-widest">Pending</span>
                                    <?php elseif($row['request_status'] == 'accepted'): ?>
                                        <span class="px-3 py-1 bg-emerald-500/10 text-emerald-400 text-[8px] font-black uppercase rounded-md border border-emerald-500/20 tracking-widest">Approved</span>
                                    <?php elseif($row['request_status'] == 'declined'): ?>
                                        <span class="px-3 py-1 bg-rose-500/10 text-rose-400 text-[8px] font-black uppercase rounded-md border border-rose-500/20 tracking-widest">Declined</span>
                                    <?php endif; ?>
                                </td>

                                <td class="py-6 px-6 text-right">
                                    <?php if($row['request_status'] == 'accepted'): ?>
                                        <button disabled class="request-btn bg-emerald-600 text-white shadow-lg shadow-emerald-900/20 cursor-default"><i class="fas fa-check-circle mr-2"></i> Your Adviser</button>
                                    <?php elseif($row['request_status'] == 'pending'): ?>
                                        <button disabled class="request-btn bg-white/5 text-amber-400 border border-amber-500/20 cursor-not-allowed"><i class="fas fa-hourglass-half mr-2"></i> Request Sent</button>
                                    <?php elseif(!empty($group_data['adviser_id'])): ?>
                                        <button disabled class="request-btn bg-white/5 border border-white/5 text-slate-600 cursor-not-allowed"><i class="fas fa-shield-alt mr-2"></i> Adviser Assigned</button>
                                    <?php elseif($has_global_pending): ?>
                                        <button disabled class="request-btn bg-white/5 border border-white/5 text-slate-600 cursor-not-allowed"><i class="fas fa-lock mr-2"></i> Pending Elsewhere</button>
                                    <?php elseif($row['handled_count'] < 4): ?>
                                        <?php if($row['request_status'] == 'declined'): ?>
                                            <button onclick="openDeclineReasonModal('<?php echo htmlspecialchars(addslashes($row['decline_reason'] ?? '')); ?>')" class="px-3 py-2 bg-rose-500/10 text-rose-400 border border-rose-500/20 rounded-xl text-[9px] font-black uppercase mr-2 hover:bg-rose-500/20 transition-all"><i class="fas fa-eye"></i> Reason</button>
                                        <?php endif; ?>
                                        <button onclick="openRequestModal('<?php echo $row['id']; ?>', '<?php echo htmlspecialchars($row['full_name']); ?>')" class="request-btn bg-gradient-to-r from-emerald-600 to-teal-500 text-white hover:brightness-110 shadow-lg active:scale-95 transform">
                                            <i class="fas fa-paper-plane mr-2"></i> <?php echo ($row['request_status'] == 'declined') ? 'Request Again' : 'Request Advisership'; ?>
                                        </button>
                                    <?php else: ?>
                                        <button disabled class="request-btn bg-white/5 border border-white/5 text-slate-600 cursor-not-allowed"><i class="fas fa-ban mr-2"></i> Slot Full</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; else: ?>
                            <tr><td colspan="5" class="py-24 text-center text-slate-500 font-bold uppercase text-[10px] italic tracking-widest">No matching faculty adviser configurations deployed.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <div id="drawer-overlay" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-[300]" onclick="closeSettingsDrawer()"></div>
    <div id="settings-drawer" class="fixed top-0 right-0 h-full w-80 bg-[#030712]/98 backdrop-blur-3xl z-[301] shadow-2xl border-l border-white/5 flex flex-col transform translate-x-full transition-transform duration-300">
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
                <div class="w-24 h-24 bg-slate-950 rounded-[2rem] border-4 border-slate-900 shadow-xl mx-auto flex items-center justify-center text-3xl text-emerald-400 mb-4"><i class="fas fa-users"></i></div>
                <h3 class="text-xl font-black text-white uppercase tracking-tight"><?php echo htmlspecialchars($group_name); ?></h3>
                <p class="text-[9px] font-black text-emerald-400 uppercase tracking-widest mb-8">Research Group Workspace Node</p>
                <div class="space-y-3 text-left">
                    <div class="p-5 rounded-3xl bg-white/5 border border-white/5 flex items-center justify-between"><div><p class="text-[8px] font-black text-slate-500 uppercase tracking-widest mb-1">Group Workspace Identity</p><p class="text-sm font-bold text-slate-300">@<?php echo htmlspecialchars($group_name); ?></p></div><i class="fas fa-id-card text-slate-700"></i></div>
                    <div class="p-5 rounded-3xl bg-white/5 border border-white/5 flex items-center justify-between"><div><p class="text-[8px] font-black text-slate-500 uppercase tracking-widest mb-1">Primary Portal Email Address</p><p class="text-sm font-bold text-slate-300"><?php echo htmlspecialchars($group_email); ?></p></div><i class="fas fa-envelope text-slate-700"></i></div>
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

    <div id="request-modal" class="fixed inset-0 bg-black/80 backdrop-blur-xl hidden z-[500] items-center justify-center p-6">
        <div id="modal-content" class="bg-gradient-to-b from-slate-900 to-black w-full max-w-md rounded-[3rem] border border-white/10 shadow-2xl overflow-hidden transform transition-all scale-95 opacity-0">
            <div class="p-8 border-b border-white/5 flex justify-between items-center bg-white/5">
                <div>
                    <h3 class="text-lg font-black uppercase text-white tracking-tight leading-none">Mentorship Request</h3>
                    <p class="text-[9px] font-black text-emerald-400 uppercase tracking-widest mt-1">Application Node Pipeline</p>
                </div>
                <button onclick="closeRequestModal()" class="w-10 h-10 rounded-xl bg-white/5 border border-white/5 text-slate-400 hover:text-red-400 transition flex items-center justify-center"><i class="fas fa-times text-xs"></i></button>
            </div>
            
            <form action="../backend/advisers/submit_adviser_request.php" method="POST" enctype="multipart/form-data" class="p-8 space-y-5">
                <input type="hidden" name="adviser_id" id="modal_adviser_id">
                
                <div class="space-y-2">
                    <label class="text-[9px] font-black uppercase text-slate-400 ml-2 tracking-widest">Selected Adviser</label>
                    <input type="text" id="modal_adviser_name" readonly class="w-full px-6 py-4 bg-black/40 border-2 border-white/5 rounded-2xl text-[11px] font-black text-slate-400 uppercase outline-none tracking-wide">
                </div>

                <div class="space-y-2">
                    <div class="flex justify-between items-center ml-2">
                        <label class="text-[9px] font-black uppercase text-slate-400 tracking-widest">Research Working Title</label>
                        <span class="text-[8px] font-black text-rose-500 uppercase tracking-widest bg-rose-500/10 px-2 py-0.5 rounded"><i class="fas fa-lock mr-1"></i>Locked</span>
                    </div>
                    <input type="hidden" name="project_title" value="<?php echo htmlspecialchars($project_title); ?>">
                    <div class="w-full px-6 py-4 bg-white/[0.02] border-2 border-white/5 text-slate-400 rounded-2xl text-[11px] font-bold uppercase select-none cursor-not-allowed tracking-wide leading-relaxed">
                        <?php echo htmlspecialchars($project_title); ?>
                    </div>
                </div>

                <div class="space-y-2">
                    <label class="text-[9px] font-black uppercase text-slate-400 ml-2 tracking-widest">Mentorship Request Letter (PDF)</label>
                    <input type="file" name="message" accept="application/pdf" required class="w-full px-6 py-4 bg-black/40 border-2 border-white/5 rounded-2xl text-[11px] font-bold uppercase text-white outline-none focus:border-emerald-500 transition-all cursor-pointer file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-[10px] file:font-black file:uppercase file:bg-emerald-500/10 file:text-emerald-400 hover:file:bg-emerald-500/20">
                </div>

                <button type="submit" class="w-full py-4 bg-gradient-to-r from-emerald-600 to-teal-500 text-white rounded-2xl text-[10px] font-black uppercase tracking-widest shadow-xl hover:brightness-110 transition-all active:scale-95 transform">
                    Send Mentorship Request
                </button>
            </form>
        </div>
    </div>

    <div id="decline-reason-modal" class="fixed inset-0 bg-black/80 backdrop-blur-xl hidden z-[500] items-center justify-center p-6">
        <div id="decline-reason-content" class="bg-gradient-to-b from-slate-900 to-black w-full max-w-sm rounded-[3rem] border border-white/10 shadow-2xl overflow-hidden transform transition-all scale-95 opacity-0">
            <div class="p-8 border-b border-white/5 flex justify-between items-center bg-white/5">
                <div><h3 class="text-lg font-black uppercase text-rose-400 tracking-tight leading-none">Declined</h3><p class="text-[9px] font-black text-slate-500 uppercase tracking-widest mt-1">Faculty Feedback</p></div>
                <button onclick="closeDeclineReasonModal()" class="text-slate-400 hover:text-red-400 transition"><i class="fas fa-times text-xs"></i></button>
            </div>
            <div class="p-8">
                <p id="decline_reason_text" class="text-sm font-bold text-slate-300 italic">Reason here</p>
            </div>
        </div>
    </div>

    <script>
        function openDeclineReasonModal(reason) {
            document.getElementById('decline_reason_text').innerText = reason || 'No specific reason provided.';
            animateIn('decline-reason-modal', 'decline-reason-content');
        }
        function closeDeclineReasonModal() { document.getElementById('decline-reason-modal').classList.replace('flex', 'hidden'); }
        function handleNotifClick() {
            if(document.getElementById('settings-popover')) document.getElementById('settings-popover').classList.add('hidden');
            document.getElementById('notif-popover').classList.toggle('hidden');
            
            const badge = document.getElementById('notif-badge');
            if (badge) badge.style.display = 'none';

            fetch('advisers.php?action=clear_student_notifications')
            .then(res => res.json())
            .then(data => { 
                document.querySelectorAll('.animate-pulse').forEach(el => el.style.display = 'none');
                document.querySelectorAll('.border-emerald-500\\/30').forEach(el => {
                    el.classList.remove('border-emerald-500/30', 'bg-emerald-500/5');
                    el.classList.add('border-white/5');
                });
            })
            .catch(err => console.error("Notification synchronization aborted:", err));
        }

        function toggleSettingsDropdown() {
            if(document.getElementById('notif-dropdown')) document.getElementById('notif-dropdown').classList.add('hidden'); 
            if(document.getElementById('notif-popover')) document.getElementById('notif-popover').classList.add('hidden');
            document.getElementById('settings-popover').classList.toggle('hidden'); 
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

        // Animated Modal Operations System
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

        // Change Password Form Execution Loop
        const passForm = document.getElementById('changePasswordForm');
        const passError = document.getElementById('password-error');
        if(passForm) {
            passForm.onsubmit = function(e) {
                e.preventDefault();
                const newP = document.getElementById('new_pass').value;
                const confP = document.getElementById('conf_pass').value;
                if(newP !== confP) { passError.innerText = "New passwords do not match!"; passError.classList.remove('hidden'); return; }
                
                const formData = new FormData(this);
                fetch('../backend/update_group_password.php', { method: 'POST', body: formData })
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

        function openRequestModal(id, name) {
            const modal = document.getElementById('request-modal');
            const content = document.getElementById('modal-content');
            document.getElementById('modal_adviser_id').value = id;
            document.getElementById('modal_adviser_name').value = name;
            modal.classList.replace('hidden', 'flex');
            setTimeout(() => {
                content.classList.remove('scale-95', 'opacity-0');
                content.classList.add('scale-100', 'opacity-100');
            }, 10);
        }

        function closeRequestModal() {
            const modal = document.getElementById('request-modal');
            const content = document.getElementById('modal-content');
            content.classList.remove('scale-100', 'opacity-100');
            content.classList.add('scale-95', 'opacity-0');
            setTimeout(() => { modal.classList.replace('flex', 'hidden'); }, 200);
        }

        window.addEventListener('DOMContentLoaded', () => {
            const urlParams = new URLSearchParams(window.location.search);
            const status = urlParams.get('status');
            const error = urlParams.get('error');

            if (status === 'sent' || status === 'success') {
                showToast("Mentorship Request Sent Successfully", "success");
            } else if (status === 'error') {
                showToast("Failed to process mentorship request pipeline", "error");
            }

            if (error === 'file_too_large') {
                const maxSize = urlParams.get('max') || '40M';
                showToast("File is too large. Maximum allowed size is " + maxSize, "error");
            } else if (error === 'missing_data') {
                showToast("Request failed. Please try again.", "error");
            }
        });

        window.onclick = function(e) {
            if (!e.target.closest('.nav-icon-container') && !e.target.closest('#settings-drawer') && !e.target.closest('#notif-popover')) {
                if(document.getElementById('settings-popover')) document.getElementById('settings-popover').classList.add('hidden');
                if(document.getElementById('notif-popover')) document.getElementById('notif-popover').classList.add('hidden');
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
</body>
</html>
