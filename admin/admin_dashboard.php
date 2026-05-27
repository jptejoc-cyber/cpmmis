<?php
// --- FIXED: ENFORCE SECURE PERSISTENT LOGIN SESSION LOOP (30 DAYS Lifespan) ---
if (session_status() === PHP_SESSION_NONE) { 
    $lifespan = 30 * 24 * 60 * 60; // 30 Days in seconds
    ini_set('session.cookie_lifetime', $lifespan);
    ini_set('session.gc_maxlifetime', $lifespan);
    session_set_cookie_params($lifespan, '/');
    session_start(); 
}

include('../backend/db_config.php');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

$current_page = basename($_SERVER['PHP_SELF']);
$admin_id = $_SESSION['user_id'];

// --- FIXED: INLINE NOTIFICATION UPDATER STATE TRIGGER ---
if (isset($_GET['action']) && $_GET['action'] === 'clear_reg_notifications') {
    mysqli_query($conn, "UPDATE notifications SET is_read = 1 WHERE message LIKE '%registered%' AND is_read = 0");
    echo json_encode(['status' => 'success']);
    exit();
}

// Fetch Admin Record
$admin_data_q = mysqli_query($conn, "SELECT * FROM admin WHERE id = '$admin_id'");
$admin_data = mysqli_fetch_assoc($admin_data_q);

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

// --- POLISHED: DYNAMIC LIVE STATUS NOTIFICATIONS ENGINE (WITH LEFT JOIN) ---
$notif_query = "SELECT n.*, g.status as live_group_status 
                FROM notifications n
                LEFT JOIN `group` g ON SUBSTRING_INDEX(n.message, ': ', -1) = g.username
                WHERE n.message LIKE '%registered%'
                AND (
                    n.message NOT LIKE '%:%' 
                    OR SUBSTRING_INDEX(n.message, ': ', -1) IN (SELECT username FROM `group`)
                )
                ORDER BY n.id DESC LIMIT 10";
$notif_res = mysqli_query($conn, $notif_query);

// REAL-TIME BASELINE READ RECOVERY
$unread_count_q = mysqli_query($conn, "SELECT COUNT(*) as total FROM notifications n
                                      WHERE n.message LIKE '%registered%'
                                      AND n.is_read = 0
                                      AND (
                                          n.message NOT LIKE '%:%' 
                                          OR SUBSTRING_INDEX(n.message, ': ', -1) IN (SELECT username FROM `group`)
                                      )");
$unread_count = mysqli_fetch_assoc($unread_count_q)['total'] ?? 0;

// Metrics
$total_pending_groups = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM `group` WHERE status = 'pending'"))['total'];
$total_active_groups = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM `group` WHERE status = 'active' OR status = 'approved'"))['total'];
$total_advisers = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM adviser"))['total'];
$total_archive = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as total FROM capstone_archive"))['total'];

// Activity Logs
$logins_q = mysqli_query($conn, "SELECT * FROM login_logs WHERE user_id = '$admin_id' AND role = 'admin' ORDER BY login_time DESC LIMIT 5");

// Approved Groups
$groups_q = mysqli_query($conn, "SELECT g.*, g.username as group_name, g.project_title, u.full_name as adviser_name, YEAR(g.created_at) as year_created
                                  FROM `group` g 
                                  LEFT JOIN adviser u ON g.adviser_id = u.id 
                                  WHERE (g.status = 'active' OR g.status = 'approved')
                                  ORDER BY g.id DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Master Command | CPMMIS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        #security-submenu { max-height: 0; overflow: hidden; transition: max-height 0.4s ease; }
        #security-submenu.open { max-height: 400px; }

        .icon-tooltip { position: relative; }
        .icon-tooltip:hover::after { content: attr(data-tip); position: absolute; top: 110%; left: 50%; transform: translateX(-50%); background: #1e293b; color: white; padding: 6px 12px; border-radius: 8px; font-size: 9px; font-weight: 800; text-transform: uppercase; z-index: 1000; display: block; }
        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.08); border-radius: 10px; }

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
            <div class="w-8 h-8 rounded-full bg-emerald-500 flex items-center justify-center"><i class="fas fa-check text-xs text-white"></i></div>
            <p id="toast-message" class="text-white font-black uppercase tracking-widest text-[10px]">Password Updated Successfully</p>
        </div>
    </div>

    <aside class="group sidebar" id="sidebar"> 
        <div class="logo-section transition-all duration-300">
            <div class="bg-white p-2 rounded-xl shadow-lg flex-none flex items-center justify-center w-12 h-12">
                <img src="../chmsu.png" class="w-10 h-10 object-contain" alt="CHMSU Logo">
            </div>
            <div class="brand-text-container">
                <span class="brand-text">CPMMIS</span>
            </div>
        </div>
        
        <nav class="flex-1 space-y-2 px-3">
            <a href="admin_dashboard.php" class="sidebar-link <?php echo ($current_page == 'admin_dashboard.php') ? 'active' : ''; ?> active">
                <i class="fas fa-th-large w-5 text-center text-sm"></i>
                <span class="sidebar-text">Dashboard</span>
            </a>
            <a href="archive.php" class="sidebar-link <?php echo ($current_page == 'archive.php') ? 'active' : ''; ?>">
                <i class="fas fa-archive w-5 text-center text-sm"></i>
                <span class="sidebar-text">Capstone Archive</span>
            </a>
            <a href="advisers.php" class="sidebar-link <?php echo ($current_page == 'advisers.php') ? 'active' : ''; ?>">
                <i class="fas fa-user-tie w-5 text-center text-sm"></i>
                <span class="sidebar-text">Advisers</span>
            </a>
            <a href="groups.php" class="sidebar-link <?php echo ($current_page == 'groups.php') ? 'active' : ''; ?>">
                <i class="fas fa-users w-5 text-center text-sm"></i>
                <span class="sidebar-text">Groups</span>
            </a>
            
            <div class="pt-4 mt-4 border-t border-white/5 space-y-2">
                <a href="reports.php" class="sidebar-link <?php echo ($current_page == 'reports.php') ? 'active' : ''; ?>">
                    <i class="fas fa-chart-pie w-5 text-center text-sm"></i>
                    <span class="sidebar-text">Report Analytics</span>
                </a>
                <a href="maintenance.php" class="sidebar-link <?php echo ($current_page == 'maintenance.php') ? 'active' : ''; ?>">
                    <i class="fas fa-tools w-5 text-center text-sm"></i>
                    <span class="sidebar-text">System Maintenance</span>
                </a>
            </div>
        </nav>
    </aside>

    <main class="flex-1 ml-0 md:ml-24 p-6 sm:p-8 lg:p-12 space-y-6 sm:space-y-10">
        <nav class="premium-card rounded-[2.5rem] px-4 sm:px-8 py-4 flex flex-wrap justify-between items-center shadow-2xl relative z-[100] gap-2">
            <div class="min-w-0 flex-1"><p class="text-[10px] font-black text-emerald-400 uppercase tracking-[0.2em] mb-1 truncate">Authenticated Admin</p><h2 class="text-lg sm:text-xl font-black text-white uppercase tracking-tight truncate">ADMIN DASHBOARD</h2></div>
            <div class="flex items-center gap-3 shrink-0">
                <div class="relative nav-icon-container">
                    <button onclick="handleNotifClick()" data-tip="Notifications" class="icon-tooltip w-12 h-12 rounded-2xl bg-white/5 border border-white/5 flex items-center justify-center hover:bg-white/10 transition relative shadow-sm">
                        <i class="fas fa-bell text-emerald-400"></i>
                        <?php if($unread_count > 0): ?><span id="notif-badge" class="absolute -top-1 -right-1 w-5 h-5 bg-red-500 text-white text-[9px] font-black rounded-full border-4 border-slate-950 flex items-center justify-center"><?php echo $unread_count; ?></span><?php endif; ?>
                    </button>
                    <div id="notif-popover" class="hidden absolute right-0 mt-3 w-80 bg-slate-900/95 backdrop-blur-2xl rounded-[2.2rem] shadow-2xl border border-white/5 z-[250] overflow-hidden animate-scale-in">
                        <div class="p-6 bg-white/5 border-b border-white/5 flex justify-between items-center"><h4 class="text-[10px] font-black uppercase text-white tracking-widest leading-none">Notifications</h4></div>
                        <div class="max-h-80 overflow-y-auto p-4 space-y-3 custom-scrollbar">
                            <?php if($notif_res && mysqli_num_rows($notif_res) > 0): 
    $all_notifs = [];
    while($row = mysqli_fetch_assoc($notif_res)) { $all_notifs[] = $row; }
    $new_notifs = array_filter($all_notifs, function($n) { return $n['is_read'] == 0; });
    $recent_notifs = array_filter($all_notifs, function($n) { return $n['is_read'] == 1; });
    $notif_groups = [
        ['label' => 'New', 'items' => $new_notifs, 'color' => 'emerald'],
        ['label' => 'Recent', 'items' => $recent_notifs, 'color' => 'slate']
    ];
    foreach($notif_groups as $group_data):
        if(count($group_data['items']) > 0):
?>
<div class="px-2 py-1 mt-1 mb-2"><p class="text-[9px] font-black uppercase text-<?php echo $group_data['color']; ?>-400 tracking-widest"><?php echo $group_data['label']; ?></p></div>
<?php foreach($group_data['items'] as $n): 
                                $msg = $n['message'];
                                    if ($n['is_read'] == 1) {
                                        $msg = preg_replace('/^New /i', '', $msg);
                                    }
                                $target_url = "groups.php?status=pending";
                                $time_display = getRelativeTime($n['created_at']);

                                // Determine System Metric Action Label String
                                $action_label = "Registration Alert";
                                $icon_markup = '<i class="fas fa-user-plus"></i>';
                                $icon_theme = 'bg-emerald-500/10 text-emerald-400';
                                
                                if (stripos($n['message'], 'submission') !== false || stripos($n['message'], 'submitted') !== false || stripos($n['message'], 'chapter') !== false) {
                                    $action_label = "Submission Status";
                                    $icon_markup = '<i class="fas fa-file-upload"></i>';
                                    $icon_theme = 'bg-indigo-500/10 text-indigo-400';
                                    $target_url = "groups.php";
                                } elseif (stripos($n['message'], 'meeting') !== false || stripos($n['message'], 'consultation') !== false) {
                                    $action_label = "Meeting Request";
                                    $icon_markup = '<i class="fas fa-handshake"></i>';
                                    $icon_theme = 'bg-purple-500/10 text-purple-400';
                                    $target_url = "reports.php";
                                } elseif (stripos($n['message'], 'archived') !== false || stripos($n['message'], 'archive') !== false) {
                                    $action_label = "Capstone Archive";
                                    $icon_markup = '<i class="fas fa-archive"></i>';
                                    $icon_theme = 'bg-blue-500/10 text-blue-400';
                                    $target_url = "archive.php";
                                }

                                // POLISHED: Evaluates status parameters dynamically against joined rows
                                $live_status = strtolower($n['live_group_status'] ?? 'pending');
                                if ($live_status === 'active' || $live_status === 'approved' || $live_status === 'accepted') {
                                    $status_badge = '<span class="text-[7px] font-black text-emerald-400 uppercase tracking-tight bg-emerald-500/10 px-2 py-0.5 rounded-md">Approved</span>';
                                } elseif ($live_status === 'declined' || $live_status === 'rejected') {
                                    $status_badge = '<span class="text-[7px] font-black text-rose-400 uppercase tracking-tight bg-rose-500/10 px-2 py-0.5 rounded-md">Decline</span>';
                                } else {
                                    $status_badge = '<span class="text-[7px] font-black text-amber-400 uppercase tracking-tight bg-amber-500/10 px-2 py-0.5 rounded-md">Pending</span>';
                                }
                            ?>
                                <a href="<?php echo $target_url; ?>" class="p-3 rounded-2xl bg-white/5 border border-white/5 flex items-center gap-4 hover:bg-white/10 block transition-all group/item">
                                    <div class="w-8 h-8 rounded-full flex items-center justify-center text-[10px] shrink-0 <?php echo $icon_theme; ?> transition-all"><?php echo $icon_markup; ?></div>
                                    <div class="flex-1 text-left min-w-0">
                                        <div class="flex justify-between items-center w-full gap-2 mb-0.5">
                                            <p class="text-[10px] font-black text-white uppercase tracking-tight group-hover/item:text-emerald-400 transition-colors truncate"><?php echo $action_label; ?></p>
                                            <div class="shrink-0"><?php echo $status_badge; ?></div>
                                        </div>
                                        <p class="text-[9px] font-bold text-slate-400 mt-0.5 uppercase line-clamp-2">
                                            <?php echo preg_replace('/^(NEW )/i', '<span class="text-emerald-400">$1</span>', htmlspecialchars($msg)); ?>
                                        </p>
                                        <p class="text-[7px] text-slate-500 uppercase font-black mt-1.5 tracking-wider"><?php echo $time_display; ?></p>
                                    </div>
                                </a>
                            <?php endforeach; endif; endforeach; else: ?><p class="text-center py-10 text-slate-500 text-[10px] font-bold uppercase italic">No new activity</p><?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="relative nav-icon-container">
                    <button onclick="toggleSettingsDropdown()" data-tip="Settings" class="icon-tooltip w-12 h-12 rounded-2xl bg-white/5 border border-white/5 flex items-center justify-center hover:bg-white/10 transition relative shadow-sm"><i class="fas fa-cog text-emerald-400"></i></button>
                    <div id="settings-popover" class="hidden absolute right-0 mt-3 w-64 bg-slate-900/95 backdrop-blur-2xl rounded-[2rem] shadow-2xl border border-white/5 z-[250] overflow-hidden animate-scale-in">
                        <div class="p-2">
                            <button onclick="openSettingsDrawer()" class="w-full flex items-center gap-4 p-5 hover:bg-white/5 transition rounded-2xl group text-left"><div class="w-8 h-8 rounded-lg bg-white/5 text-slate-400 flex items-center justify-center group-hover:bg-emerald-600 group-hover:text-white transition-all"><i class="fas fa-sliders-h text-xs"></i></div><p class="text-[11px] font-black uppercase text-slate-200 tracking-tight">Settings and Privacy</p></button>
                            <div class="h-px bg-white/5 my-1 mx-4"></div>
                            <a href="../backend/auth/logout.php" class="w-full flex items-center gap-4 p-5 hover:bg-rose-950/20 transition rounded-2xl group text-left text-rose-400 font-black uppercase text-[11px]"><div class="w-8 h-8 rounded-lg bg-rose-500/10 text-rose-400 flex items-center justify-center group-hover:bg-rose-600 group-hover:text-white transition-all"><i class="fas fa-sign-out-alt text-xs"></i></div>Logout</a>
                        </div>
                    </div>
                </div>
            </div>
        </nav>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
            <div class="stat-card p-4 sm:p-8 rounded-[2.5rem] flex items-center justify-between shadow-xl"><div class="min-w-0 flex-1"><p class="text-[10px] font-black text-slate-500 uppercase tracking-widest mb-1 truncate">Pending Groups</p><h2 class="text-3xl font-black text-white"><?php echo $total_pending_groups; ?></h2></div><div class="w-14 h-14 bg-amber-500/10 text-amber-500 rounded-3xl flex items-center justify-center text-xl shrink-0"><i class="fas fa-clock"></i></div></div>
            <div class="stat-card p-4 sm:p-8 rounded-[2.5rem] flex items-center justify-between shadow-xl"><div class="min-w-0 flex-1"><p class="text-[10px] font-black text-slate-500 uppercase tracking-widest mb-1 truncate">Active Groups</p><h2 class="text-3xl font-black text-white"><?php echo $total_active_groups; ?></h2></div><div class="w-14 h-14 bg-blue-500/10 text-blue-400 rounded-3xl flex items-center justify-center text-xl shrink-0"><i class="fas fa-users"></i></div></div>
            <div class="stat-card p-4 sm:p-8 rounded-[2.5rem] flex items-center justify-between shadow-xl"><div class="min-w-0 flex-1"><p class="text-[10px] font-black text-slate-500 uppercase tracking-widest mb-1 truncate">Advisers</p><h2 class="text-3xl font-black text-white"><?php echo $total_advisers; ?></h2></div><div class="w-14 h-14 bg-indigo-500/10 text-indigo-400 rounded-3xl flex items-center justify-center text-xl shrink-0"><i class="fas fa-user-tie"></i></div></div>
            <div class="stat-card p-4 sm:p-8 rounded-[2.5rem] flex items-center justify-between shadow-xl"><div class="min-w-0 flex-1"><p class="text-[10px] font-black text-slate-500 uppercase tracking-widest mb-1 truncate">Capstone Archive</p><h2 class="text-3xl font-black text-white"><?php echo $total_archive; ?></h2></div><div class="w-14 h-14 bg-emerald-500/10 text-emerald-400 rounded-3xl flex items-center justify-center text-xl shrink-0"><i class="fas fa-book"></i></div></div>
        </div>

        <section class="premium-card rounded-[3.5rem] shadow-2xl overflow-hidden">
            <div class="p-4 sm:p-8 lg:p-10 border-b border-white/5 flex flex-col md:flex-row justify-between items-center gap-4 sm:gap-6">
                <div><h3 class="text-base sm:text-lg font-black uppercase text-white tracking-tight">Active Group Monitoring</h3><p class="text-[9px] font-bold text-emerald-400 uppercase tracking-widest mt-1">Real-time Research tracking</p></div>
                <button onclick="openProgressModal()" class="px-4 sm:px-6 py-3 sm:py-4 bg-gradient-to-r from-emerald-600 to-teal-500 text-white rounded-2xl text-[10px] font-black uppercase hover:brightness-110 transition-all shadow-lg flex items-center gap-3 shrink-0"><i class="fas fa-chart-pie"></i> Progress Metrics</button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="bg-white/5 text-[9px] font-black uppercase tracking-widest text-slate-400 border-b border-white/5">
                        <tr><th class="px-4 sm:px-10 py-4 sm:py-6">Group Name</th><th class="px-4 sm:px-10 py-4 sm:py-6">Capstone Title</th><th class="px-4 sm:px-10 py-4 sm:py-6 text-center">Adviser</th><th class="px-4 sm:px-10 py-4 sm:py-6 text-center">Health Status</th><th class="px-4 sm:px-10 py-4 sm:py-6 text-right">Action</th></tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        <?php 
                        mysqli_data_seek($groups_q, 0); 
                        while($row = mysqli_fetch_assoc($groups_q)): 
                            $gid = $row['id'];
                            $adv_id = $row['adviser_id'];

                            $health_status = 'On Track';
                            $health_color = 'emerald';
                            $health_icon = 'fa-check-circle';

                            if ($adv_id) {
                                $tasks_q = mysqli_query($conn, "SELECT id, deadline FROM adviser_tasks WHERE adviser_id = '$adv_id' AND task_type = 'chapter'");
                                if ($tasks_q && mysqli_num_rows($tasks_q) > 0) {
                                    $now = time();
                                    $current_worst = 0; // 0=On Track, 1=Needs Attention, 2=At Risk
                                    
                                    while ($t = mysqli_fetch_assoc($tasks_q)) {
                                        $tid = $t['id'];
                                        $deadline_time = strtotime($t['deadline']);
                                        $diff_days = ($deadline_time - $now) / 86400;
                                        
                                        $sub_q = mysqli_query($conn, "SELECT id FROM group_submissions WHERE group_id = '$gid' AND task_id = '$tid' LIMIT 1");
                                        if (mysqli_num_rows($sub_q) == 0) {
                                            if ($diff_days < 0) {
                                                $current_worst = 2; // At Risk (Worst)
                                                break;
                                            } elseif ($diff_days <= 3) {
                                                if ($current_worst < 2) {
                                                    $current_worst = 1; // Needs Attention
                                                }
                                            }
                                        }
                                    }
                                    
                                    if ($current_worst == 2) {
                                        $health_status = 'At Risk';
                                        $health_color = 'rose';
                                        $health_icon = 'fa-exclamation-triangle';
                                    } elseif ($current_worst == 1) {
                                        $health_status = 'Needs Attention';
                                        $health_color = 'amber';
                                        $health_icon = 'fa-exclamation-circle';
                                    }
                                }
                            }
                        ?>
                        <tr class="hover:bg-white/5 transition-all group">
                            <td class="px-4 sm:px-10 py-4 sm:py-6"><span class="font-extrabold text-white uppercase text-xs"><?php echo htmlspecialchars($row['group_name']); ?></span></td>
                            <td class="px-4 sm:px-10 py-4 sm:py-6"><p class="text-[11px] font-bold text-slate-300 uppercase tracking-tight line-clamp-2 max-w-xs"><?php echo $row['project_title'] ?: 'Untitled'; ?></p></td>
                            <td class="px-4 sm:px-10 py-4 sm:py-6 text-center">
                                <span class="px-4 py-1.5 rounded-full bg-emerald-500/10 text-emerald-400 text-[9px] font-black border border-emerald-500/20 uppercase">
                                    <?php echo !empty($row['adviser_name']) ? strtoupper($row['adviser_name']) : 'NO ADVISER ASSIGNED'; ?>
                                </span>
                            </td>
                            <td class="px-4 sm:px-10 py-4 sm:py-6 text-center">
                                <span class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-<?php echo $health_color; ?>-500/10 text-<?php echo $health_color; ?>-400 border border-<?php echo $health_color; ?>-500/20 text-[9px] font-black uppercase<?php echo ($health_color === 'amber') ? ' animate-pulse' : ''; ?>">
                                    <i class="fas <?php echo $health_icon; ?>"></i> <?php echo $health_status; ?>
                                </span>
                            </td>
                            <td class="px-4 sm:px-10 py-4 sm:py-6 text-right"><a href="group_stats.php?id=<?php echo $row['id']; ?>" class="inline-flex items-center justify-center w-10 h-10 rounded-xl bg-white/5 border border-white/10 text-emerald-400 hover:bg-emerald-600 hover:text-white transition shadow-sm"><i class="fas fa-eye text-xs"></i></a></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <div id="drawer-overlay" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-[300]" onclick="closeSettingsDrawer()"></div>
    <div id="settings-drawer" class="fixed top-0 right-0 h-full w-80 z-[301] shadow-2xl flex flex-col transform translate-x-full transition-transform duration-300">
        <div class="p-8 border-b border-white/5 flex justify-between items-center bg-white/5">
            <div><h2 class="text-lg font-black uppercase text-white leading-none tracking-tight">Settings</h2><p class="text-[9px] font-bold text-emerald-400 uppercase tracking-widest mt-1">Privacy & Control</p></div>
            <button onclick="closeSettingsDrawer()" class="w-10 h-10 rounded-xl bg-white/5 text-slate-400 hover:text-red-400 transition"><i class="fas fa-times"></i></button>
        </div>
        <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4">
            <div class="bg-white/5 rounded-[1.5rem] border border-white/5 overflow-hidden">
                <button onclick="toggleSecurityMenu()" class="w-full flex items-center justify-between p-5 hover:bg-white/5 transition group text-left">
                    <div class="flex items-center gap-4">
                        <div class="w-10 h-10 rounded-xl bg-black/40 text-emerald-400 flex items-center justify-center shadow-sm group-hover:bg-emerald-600 group-hover:text-white transition-all"><i class="fas fa-shield-alt"></i></div>
                        <div><p class="text-[11px] font-black uppercase text-slate-200 leading-none">Security & Password</p><p class="text-[9px] font-bold text-slate-400 uppercase mt-1">Protection</p></div>
                    </div>
                    <i id="security-chevron" class="fas fa-chevron-right text-slate-500 text-xs transition-transform duration-300"></i>
                </button>
                <div id="security-submenu" class="max-h-0 overflow-hidden transition-all duration-300 px-5 space-y-1">
                    <button onclick="openLoginsModal()" class="w-full text-left py-3 px-4 rounded-xl text-[10px] font-black uppercase text-slate-400 hover:bg-white/5 hover:text-emerald-400 transition flex items-center gap-3"><i class="fas fa-history text-[8px]"></i> Login Activity</button>
                    <button onclick="openPasswordModal()" class="w-full text-left py-3 px-4 rounded-xl text-[10px] font-black uppercase text-slate-400 hover:bg-white/5 hover:text-emerald-400 transition flex items-center gap-3"><i class="fas fa-key text-[8px]"></i> Change Password</button>
                </div>
            </div>
            <button onclick="openProfileModal()" class="w-full flex items-center justify-between p-5 rounded-[1.5rem] bg-white/5 border border-white/5 hover:bg-emerald-950/20 transition group text-left">
                <div class="flex items-center gap-4"><div class="w-10 h-10 rounded-xl bg-black/40 text-emerald-400 flex items-center justify-center shadow-sm group-hover:bg-emerald-600 group-hover:text-white transition-all"><i class="fas fa-user-circle"></i></div><div><p class="text-[11px] font-black uppercase text-slate-200 leading-none">Profile & Details</p><p class="text-[9px] font-bold text-slate-400 uppercase mt-1">Master Information</p></div></div><i class="fas fa-chevron-right text-slate-500 text-xs"></i>
            </button>
        </div>
    </div>

    <div id="profile-modal" class="fixed inset-0 bg-black/80 backdrop-blur-xl hidden z-[500] items-center justify-center p-6">
        <div id="profile-content" class="bg-gradient-to-b from-slate-900 to-black w-full max-w-md rounded-[3rem] border border-white/10 shadow-2xl overflow-hidden transform transition-all scale-95 opacity-0">
            <div class="h-32 bg-emerald-600/20 relative"><button onclick="closeProfileModal()" class="absolute top-6 right-6 w-8 h-8 rounded-full bg-white/10 text-white hover:bg-white/20 transition"><i class="fas fa-times text-xs"></i></button></div>
            <div class="px-8 pb-10 -mt-12 relative text-center">
                <div class="w-24 h-24 bg-slate-950 rounded-[2rem] border-4 border-slate-900 shadow-xl mx-auto flex items-center justify-center text-3xl text-emerald-400 mb-4"><i class="fas fa-user-shield"></i></div>
                <h3 class="text-xl font-black text-white uppercase tracking-tight"><?php echo htmlspecialchars($admin_data['full_name']); ?></h3>
                <p class="text-[9px] font-black text-emerald-400 uppercase tracking-widest mb-8">Administrator Profile</p>
                <div class="space-y-3 text-left">
                    <div class="p-5 rounded-3xl bg-white/5 border border-white/5 flex items-center justify-between"><div><p class="text-[8px] font-black text-slate-500 uppercase tracking-widest mb-1">Authenticated Username</p><p class="text-sm font-bold text-slate-300">@<?php echo htmlspecialchars($admin_data['username']); ?></p></div><i class="fas fa-id-card text-slate-700"></i></div>
                    <div class="p-5 rounded-3xl bg-white/5 border border-white/5 flex items-center justify-between"><div><p class="text-[8px] font-black text-slate-500 uppercase tracking-widest mb-1">Primary Email Address</p><p class="text-sm font-bold text-slate-300"><?php echo htmlspecialchars($admin_data['email']); ?></p></div><i class="fas fa-envelope text-slate-700"></i></div>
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

    <div id="logins-modal" class="fixed inset-0 bg-black/80 backdrop-blur-xl hidden z-[500] items-center justify-center p-6"><div id="logins-content" class="bg-gradient-to-b from-slate-900 to-black w-full max-w-md rounded-[2.5rem] border border-white/10 shadow-2xl transform scale-95 opacity-0 overflow-hidden"><div class="p-8 border-b bg-white/5 border-white/5 flex justify-between items-center text-white font-black uppercase"><h3>Login Activity</h3><button onclick="closeLoginsModal()" class="text-slate-400 hover:text-red-400 transition">X</button></div><div class="p-8 space-y-4 max-h-[400px] overflow-y-auto custom-scrollbar"><?php if($logins_q && mysqli_num_rows($logins_q) > 0): mysqli_data_seek($logins_q, 0); while($log = mysqli_fetch_assoc($logins_q)): ?><div class="p-4 bg-white/5 border border-white/5 rounded-2xl flex items-center gap-3"><div class="w-8 h-8 rounded-full bg-blue-500/10 text-blue-400 flex items-center justify-center"><i class="fas fa-sign-in-alt text-xs"></i></div><span class="text-[10px] font-bold text-slate-300"><?php echo date('M d, Y | g:i A', strtotime($log['login_time'])); ?></span></div><?php endwhile; endif; ?></div></div></div>

    <div id="progress-modal" class="fixed inset-0 bg-black/80 backdrop-blur-xl hidden z-[400] items-center justify-center p-6">
        <div id="progress-content" class="bg-slate-950 w-full max-w-6xl rounded-[3rem] border border-white/10 shadow-2xl overflow-hidden transform transition-all scale-95 opacity-0 flex flex-col md:flex-row h-[85vh]">
            <div class="w-full md:w-72 bg-white/5 border-r border-white/5 flex flex-col">
                <div class="p-8 border-b border-white/5"><h4 class="text-[10px] font-black uppercase text-slate-500 tracking-[0.2em] mb-1">Timeline</h4><p class="text-xs font-extrabold text-white uppercase">Academic Years</p></div>
                <div class="flex-1 overflow-y-auto custom-scrollbar p-4 space-y-2">
                    <?php 
                        $year_list_q = mysqli_query($conn, "SELECT DISTINCT YEAR(created_at) as yr FROM `group` ORDER BY yr DESC");
                        $is_first = true;
                        while($y_row = mysqli_fetch_assoc($year_list_q)):
                            $yr = $y_row['yr']; $ay_label = $yr . "-" . ($yr + 1);
                    ?>
                    <button onclick="initChart('<?php echo $yr; ?>', this)" class="year-btn w-full flex items-center justify-between p-4 rounded-2xl transition-all group <?php echo $is_first ? 'bg-gradient-to-r from-emerald-600 to-teal-500 text-white shadow-lg active-year' : 'hover:bg-white/5 text-slate-400'; ?>">
                        <span class="text-[11px] font-black uppercase tracking-tight"><?php echo $ay_label; ?></span>
                        <i class="fas fa-check-circle text-[10px] <?php echo $is_first ? 'opacity-100' : 'opacity-0'; ?> transition-opacity"></i>
                    </button>
                    <?php $is_first = false; endwhile; ?>
                </div>
            </div>
            <div class="flex-1 flex flex-col bg-transparent">
                <div class="p-8 border-b border-white/5 flex justify-between items-center">
                    <div><h3 class="text-xl font-black uppercase text-white leading-none">Visual Analytics</h3><p class="text-[9px] font-bold text-emerald-400 uppercase tracking-widest mt-1">Real-time Completion percentage</p></div>
                    <button onclick="closeProgressModal()" class="w-10 h-10 rounded-xl bg-slate-50 text-slate-400 hover:text-red-500 transition-all flex items-center justify-center"><i class="fas fa-times text-xs"></i></button>
                </div>
                <div class="flex-1 p-10 relative"><canvas id="progressChart"></canvas></div>
            </div>
        </div>
    </div>

    <script>
        function handleNotifClick() {
            if(document.getElementById('settings-popover')) document.getElementById('settings-popover').classList.add('hidden'); 
            document.getElementById('notif-popover').classList.toggle('hidden'); 
            const badge = document.getElementById('notif-badge'); 
            if(badge) {
                badge.style.display = 'none'; 
                fetch('?action=clear_reg_notifications')
                .then(res => res.json())
                .then(data => { console.log("Database read state synchronized successfully."); })
                .catch(err => console.error("Notification sync error:", err));
            } 
        }

        function toggleSettingsDropdown() {
            if(document.getElementById('notif-dropdown')) document.getElementById('notif-dropdown').classList.add('hidden'); document.getElementById('settings-popover').classList.toggle('hidden'); }
        function openSettingsDrawer() { document.getElementById('settings-popover').classList.add('hidden'); document.getElementById('drawer-overlay').classList.remove('hidden'); document.getElementById('settings-drawer').classList.add('open'); document.getElementById('settings-drawer').classList.remove('translate-x-full'); }
        function closeSettingsDrawer() { document.getElementById('drawer-overlay').classList.add('hidden'); document.getElementById('settings-drawer').classList.add('translate-x-full'); document.getElementById('settings-drawer').classList.remove('open'); }
        function toggleSecurityMenu() { const sub = document.getElementById('security-submenu'); const chev = document.getElementById('security-chevron'); if (sub.style.maxHeight === "0px" || sub.style.maxHeight === "") { sub.style.maxHeight = "400px"; chev.classList.add('rotate-90'); } else { sub.style.maxHeight = "0px"; chev.classList.remove('rotate-90'); } }

        function animateIn(id, contentId) { const m = document.getElementById(id); const c = document.getElementById(contentId); m.classList.remove('hidden'); m.classList.add('flex'); setTimeout(() => { c.classList.remove('scale-95', 'opacity-0'); c.classList.add('scale-100', 'opacity-100'); }, 10); }
        function openLoginsModal() { animateIn('logins-modal', 'logins-content'); }
        function closeLoginsModal() { document.getElementById('logins-modal').classList.replace('flex', 'hidden'); }
        function openPasswordModal() { animateIn('password-modal', 'password-content'); }
        function closePasswordModal() { document.getElementById('password-modal').classList.replace('flex', 'hidden'); }
        function openProfileModal() { animateIn('profile-modal', 'profile-content'); }
        function closeProfileModal() { document.getElementById('profile-modal').classList.replace('flex', 'hidden'); }
        function openProgressModal() { animateIn('progress-modal', 'progress-content'); initChart(); }
        function closeProgressModal() { document.getElementById('progress-modal').classList.add('hidden'); }

        function togglePass(id, btn) { const input = document.getElementById(id); const icon = btn.querySelector('i'); if (input.type === "password") { input.type = "text"; icon.classList.replace('fa-eye', 'fa-eye-slash'); } else { input.type = "password"; icon.classList.replace('fa-eye-slash', 'fa-eye'); } }

        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('open');
            document.getElementById('sidebar-backdrop').classList.toggle('open');
        }

        const passForm = document.getElementById('changePasswordForm');
        const passError = document.getElementById('password-error');
        passForm.onsubmit = function(e) {
            e.preventDefault();
            const newP = document.getElementById('new_pass').value;
            const confP = document.getElementById('conf_pass').value;
            if(newP !== confP) { passError.innerText = "New passwords do not match!"; passError.classList.remove('hidden'); return; }
            const formData = new FormData(this);
            fetch('../backend/auth/update_admin_password.php', { method: 'POST', body: formData })
            .then(res => res.text()).then(data => {
                const response = data.trim();
                if(response === 'success') { closePasswordModal(); showToast("Password successfully changed"); passForm.reset(); passError.classList.add('hidden'); }
                else if(response === 'incorrect_current') { passError.innerText = "Current password you entered is incorrect"; passError.classList.remove('hidden'); }
                else { passError.innerText = response; passError.classList.remove('hidden'); }
            });
        };

        function showToast(msg) {
            const toast = document.getElementById('toast-container');
            document.getElementById('toast-message').innerText = msg;
            toast.classList.remove('-translate-y-20', 'opacity-0'); toast.classList.add('translate-y-0', 'opacity-100');
            setTimeout(() => { toast.classList.add('-translate-y-20', 'opacity-0'); toast.classList.remove('translate-y-0', 'opacity-100'); }, 3000);
        }

        let myChart = null;
        function initChart(year = null, element = null) {
            if(element) {
                document.querySelectorAll('.year-btn').forEach(btn => {
                    btn.classList.remove('bg-gradient-to-r', 'from-emerald-600', 'to-teal-500', 'text-white', 'shadow-lg', 'active-year'); btn.classList.add('hover:bg-white/5', 'text-slate-400');
                    const icon = btn.querySelector('i'); if(icon) icon.classList.add('opacity-0');
                });
                element.classList.add('bg-gradient-to-r', 'from-emerald-600', 'to-teal-500', 'text-white', 'shadow-lg'); element.classList.remove('hover:bg-white/5', 'text-slate-400');
                const check = element.querySelector('i'); if(check) check.classList.remove('opacity-0');
            }
            const ctx = document.getElementById('progressChart').getContext('2d');
            if (myChart) myChart.destroy();
            const labels = [<?php mysqli_data_seek($groups_q, 0); while($g = mysqli_fetch_assoc($groups_q)) echo "'".addslashes($g['group_name'])."',"; ?>];
            const progressData = [<?php mysqli_data_seek($groups_q, 0); while($g = mysqli_fetch_assoc($groups_q)){ $gid = $g['id']; $sq = mysqli_query($conn, "SELECT MAX(chapter_number) as chap FROM group_submissions WHERE group_id = '$gid'"); $chap = mysqli_fetch_assoc($sq)['chap'] ?? 0; echo ($chap * 20) . ","; } ?>];
            
            const colors = ['#10b981', '#f59e0b', '#3b82f6', '#8b5cf6', '#ef4444', '#06b6d4'];
            myChart = new Chart(ctx, {
                type: 'bar',
                data: { labels: labels, datasets: [{ label: 'Progress (%)', data: progressData, backgroundColor: labels.map((_, i) => colors[i % colors.length]), borderRadius: 12, barThickness: 35 }] },
                options: { 
                    responsive: true, 
                    maintainAspectRatio: false, 
                    scales: { 
                        y: { beginAtZero: true, max: 100, grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: '#94a3b8', font: { weight: '800' } } }, 
                        x: { grid: { display: false }, ticks: { color: '#94a3b8', font: { weight: '800' } } } 
                    },
                    plugins: {
                        legend: { labels: { color: '#f8fafc', font: { family: 'Plus Jakarta Sans', weight: '700' } } }
                    }
                }
            });
        }

        window.onclick = function(e) { if (!e.target.closest('.nav-icon-container') && !e.target.closest('#settings-drawer') && !e.target.closest('#notif-popover')) { document.getElementById('settings-popover').classList.add('hidden'); document.getElementById('notif-popover').classList.add('hidden'); } }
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