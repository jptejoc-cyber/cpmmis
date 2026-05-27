<?php
session_start();
include('../backend/db_config.php');

// Security Gate
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'adviser') {
    header("Location: ../index.php");
    exit();
}

$group_id = isset($_GET['id']) ? mysqli_real_escape_string($conn, $_GET['id']) : 0;
$adviser_id = $_SESSION['user_id'];

// Fetch group details and verify ownership
$group_q = mysqli_query($conn, "SELECT * FROM `group` WHERE id = '$group_id' AND adviser_id = '$adviser_id'");
$group = mysqli_fetch_assoc($group_q);

// Fetch Adviser Data
$adviser_q = mysqli_query($conn, "SELECT * FROM adviser WHERE id = '$adviser_id'");
$adviser_data = mysqli_fetch_assoc($adviser_q);

// Fetch last 3 successful logins
$logins_q = mysqli_query($conn, "SELECT * FROM login_logs WHERE user_id = '$adviser_id' AND role = 'adviser' ORDER BY login_time DESC LIMIT 3");

if (!$group) {
    die("<div style='font-family:sans-serif; text-align:center; margin-top:50px;'>
            <h2 style='color:#ef4444;'>ACCESS DENIED</h2>
            <p>You are not authorized to view this group.</p>
            <a href='adviser_dashboard.php'>Return to Dashboard</a>
         </div>");
}

/**
 * 1. Progress Tracking Logic
 */
$chapters = [1 => 'Pending', 2 => 'Pending', 3 => 'Pending', 4 => 'Pending', 5 => 'Pending'];
$approved_files = []; // stores file_path per chapter for final project download
$progress_q = mysqli_query($conn, "SELECT chapter_number, file_path FROM group_submissions WHERE group_id = '$group_id' AND status = 'approved' ORDER BY chapter_number ASC");
if($progress_q) {
    while ($row = mysqli_fetch_assoc($progress_q)) {
        $ch = $row['chapter_number'];
        if (isset($chapters[$ch])) {
            $chapters[$ch] = 'Completed';
            $approved_files[$ch] = $row['file_path'];
        }
    }
}
$completed_count = count(array_filter($chapters, fn($s) => $s === 'Completed'));
$percent = $completed_count * 20;
$all_chapters_complete = ($completed_count === 5); // Final Project unlocks when all 5 chapters approved

// Compute Health Status dynamically (mirrors adviser_dashboard.php)
$health_status = 'on_track';
$tasks_q = mysqli_query($conn, "SELECT id, deadline FROM adviser_tasks WHERE adviser_id = '$adviser_id' AND task_type = 'chapter'");
if ($tasks_q && mysqli_num_rows($tasks_q) > 0) {
    $now = time();
    while ($t = mysqli_fetch_assoc($tasks_q)) {
        $task_id = $t['id'];
        if (empty($t['deadline'])) continue;
        
        $deadline_time = strtotime($t['deadline']);
        $diff_days = ($deadline_time - $now) / 86400;

        $sub_q = mysqli_query($conn, "SELECT id FROM group_submissions WHERE task_id = '$task_id' AND group_id = '$group_id'");
        $has_submitted = ($sub_q && mysqli_num_rows($sub_q) > 0);

        if (!$has_submitted) {
            if ($diff_days < 0) {
                $health_status = 'at_risk';
                break; // Worst status wins
            } elseif ($diff_days <= 3) {
                if ($health_status !== 'at_risk') {
                    $health_status = 'needs_attention';
                }
            }
        }
    }
}

/**
 * 2. Data Fetching
 */
$submissions_result = mysqli_query($conn, "SELECT * FROM group_submissions WHERE group_id = '$group_id' ORDER BY submitted_at DESC");
$meetings_result = mysqli_query($conn, "SELECT * FROM meeting_requests WHERE group_id = '$group_id' ORDER BY created_at DESC");

// FETCH UNREAD NOTIFICATIONS FOR THIS ADVISER
$unread_q = mysqli_query($conn, "SELECT COUNT(*) as unread FROM notifications WHERE user_id = '$adviser_id' AND user_role = 'adviser' AND is_read = 0");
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
    <title>Review: <?php echo htmlspecialchars($group['username']); ?> | CPMMIS</title>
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

        #profile-content, #password-content, #logins-content { background: rgba(15, 23, 42, 0.95); backdrop-filter: blur(40px); border: 1px solid rgba(255, 255, 255, 0.1); color: #f8fafc; }
        #settings-drawer { transform: translateX(100%); transition: transform 0.4s cubic-bezier(0.4, 0, 0.2, 1); background: rgba(3, 7, 18, 0.98); backdrop-filter: blur(40px); border-left: 1px solid rgba(255, 255, 255, 0.08); }
        #settings-drawer.open { transform: translateX(0); }
        #security-submenu { max-height: 0; overflow: hidden; transition: max-height 0.4s ease; }
        #security-submenu.open { max-height: 400px; }

        .icon-tooltip { position: relative; }
        .icon-tooltip:hover::after { content: attr(data-tip); position: absolute; top: 110%; left: 50%; transform: translateX(-50%); background: #1e293b; color: white; padding: 6px 12px; border-radius: 8px; font-size: 9px; font-weight: 800; text-transform: uppercase; tracking-spacing: 0.1em; white-space: nowrap; z-index: 1000; display: block; }
        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.08); border-radius: 10px; }
        @keyframes scale-in { from { opacity: 0; transform: scale(0.95) translateY(-10px); } to { opacity: 1; transform: scale(1) translateY(0); } }
        .animate-scale-in { animation: scale-in 0.2s ease-out; }

        @keyframes highlightFade {
            0% { background-color: rgba(59, 130, 246, 0.1); border-left: 4px solid #3b82f6; }
            100% { background-color: transparent; border-left: 4px solid transparent; }
        }
        .highlight-row { animation: highlightFade 3s ease-in-out forwards; }

        .milestone-item {
            background: rgba(255, 255, 255, 0.01);
            border: 1px solid rgba(255, 255, 255, 0.03);
            border-radius: 1.25rem;
            padding: 1rem 1.25rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 0.75rem;
            transition: all 0.3s ease;
        }
        .milestone-item:hover {
            border-color: rgba(16, 185, 129, 0.2);
            background: rgba(255, 255, 255, 0.03);
        }
        .milestone-number {
            width: 32px;
            height: 32px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 11px;
            color: #64748b;
            margin-right: 1rem;
        }
        .milestone-item.completed .milestone-number {
            background: var(--chmsu-green);
            color: white;
            box-shadow: 0 0 15px rgba(16, 185, 129, 0.4);
        }
        th { font-size: 9px !important; letter-spacing: 0.1em; }
        td { padding: 1rem 0.75rem !important; }
    </style>
</head>
<body class="min-h-screen flex">

    <div class="ambient-glow"></div>

    <div id="toast-container" class="fixed top-5 left-1/2 -translate-x-1/2 z-[999] transform -translate-y-20 transition-all duration-500 opacity-0 pointer-events-none">
        <div class="bg-slate-950 text-white px-8 py-4 rounded-[2rem] shadow-2xl flex items-center gap-4 border border-emerald-500/20">
            <div class="w-8 h-8 rounded-full bg-emerald-500 flex items-center justify-center"><i id="toast-icon" class="fas fa-check text-xs text-white"></i></div>
            <p id="toast-message" class="text-white font-black uppercase tracking-widest text-[10px]">Action Successful</p>
        </div>
    </div>

    

    <main class="flex-1 w-full max-w-7xl mx-auto p-8 lg:p-12 space-y-10">
        
        <nav class="premium-card rounded-[2.5rem] px-8 py-4 flex justify-between items-center shadow-2xl relative z-[100]">
            <div>
                <a href="adviser_dashboard.php" class="text-[9px] font-black text-emerald-400 uppercase tracking-widest hover:text-white transition block mb-1">
                    <i class="fas fa-arrow-left mr-1"></i> BACK TO ADVISER DASHBOARD
                </a>
                <div class="flex items-center gap-3 flex-wrap">
                    <h1 class="text-xl font-black text-white uppercase tracking-tight"><?php echo htmlspecialchars($group['username']); ?></h1>
                    <?php
                        $hs_label = 'On Track';
                        $hs_icon  = 'fa-check-circle';
                        $hs_color = 'emerald';
                        if ($health_status === 'need_attention' || $health_status === 'needs_attention' || $health_status === 'need attention') {
                            $hs_label = 'Need Attention'; $hs_icon = 'fa-exclamation-triangle'; $hs_color = 'amber';
                        } elseif ($health_status === 'at_risk' || $health_status === 'at risk') {
                            $hs_label = 'At Risk'; $hs_icon = 'fa-times-circle'; $hs_color = 'rose';
                        }
                    ?>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[8px] font-black uppercase tracking-widest bg-<?php echo $hs_color; ?>-500/10 text-<?php echo $hs_color; ?>-400 border border-<?php echo $hs_color; ?>-500/20">
                        <i class="fas <?php echo $hs_icon; ?> text-[8px]"></i>
                        <?php echo $hs_label; ?>
                    </span>
                </div>
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider line-clamp-1 max-w-xl mt-0.5"><?php echo htmlspecialchars($group['project_title'] ?: 'UNTITLED RESEARCH SPACE'); ?></p>
            </div>
            
            <div class="flex items-center gap-4">
                <div class="bg-white/5 rounded-2xl px-5 py-2.5 flex items-center shadow-sm border border-white/5 gap-4">
                    <div class="text-right">
                        <p class="text-[8px] font-black text-slate-500 uppercase tracking-widest mb-0.5">COMPLETION RATE</p>
                        <p class="text-lg font-black text-white leading-none"><?php echo $percent; ?>%</p>
                    </div>
                    <div class="w-10 h-10 bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 rounded-xl flex items-center justify-center text-xs font-black">
                        <?php echo $completed_count; ?>/5
                    </div>
                </div>

                <div class="relative nav-icon-container">
                    <button onclick="handleNotifClick()" data-tip="Notifications" class="icon-tooltip w-12 h-12 rounded-2xl bg-white/5 border border-white/5 flex items-center justify-center hover:bg-white/10 transition relative shadow-sm">
                        <i class="fas fa-bell text-emerald-400"></i>
                        <?php if($unread_count > 0): ?>
                            <span id="notif-count" class="absolute -top-1 -right-1 min-w-[18px] h-[18px] bg-red-500 text-white text-[8px] font-black rounded-full border-4 border-slate-950 flex items-center justify-center"><?php echo $unread_count; ?></span>
                        <?php endif; ?>
                    </button>

                    <div id="notif-dropdown" class="hidden absolute right-0 mt-3 w-80 bg-slate-900/95 backdrop-blur-2xl rounded-[2.2rem] shadow-2xl border border-white/5 z-[250] overflow-hidden animate-scale-in">
                        <div class="p-6 bg-white/5 border-b border-white/5 flex justify-between items-center"><h4 class="text-[10px] font-black uppercase text-white tracking-widest leading-none">Notifications</h4></div>
                        <div class="max-h-80 overflow-y-auto p-4 space-y-3 custom-scrollbar">
                            <?php
                            // POLISHED NOTIFICATIONS ENGINE: Checks table constraints dynamically so purged assets auto-vanish instantly
                            $notif_list = mysqli_query($conn, "SELECT n.* FROM notifications n WHERE n.user_id = '$adviser_id' AND n.user_role = 'adviser' ORDER BY n.created_at DESC LIMIT 15");
                            if(mysqli_num_rows($notif_list) > 0):
                                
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
                                        $check_status_q = mysqli_query($conn, "SELECT ar.status FROM adviser_requests ar INNER JOIN `group` g ON ar.group_id = g.id WHERE g.username = '$extracted_username' AND ar.adviser_id = '$adviser_id' ORDER BY ar.created_at DESC LIMIT 1");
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
                            <?php endforeach; endif; endforeach; else: ?>
                                <p class="text-center text-slate-500 text-[10px] py-10 font-black uppercase italic">No notifications detected</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="relative nav-icon-container">
                    <button onclick="toggleSettingsDropdown()" data-tip="Settings" class="icon-tooltip w-12 h-12 rounded-2xl bg-white/5 border border-white/5 flex items-center justify-center hover:bg-white/10 transition relative shadow-sm">
                        <i class="fas fa-cog text-emerald-400"></i>
                    </button>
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
        

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 mt-8">
            <!-- MILESTONE CHECKLIST -->
            <div class="lg:col-span-4 space-y-8">
                <div class="premium-card rounded-[2.5rem] p-8 shadow-xl relative overflow-hidden border border-white/5">
                    <div class="absolute top-0 right-0 w-32 h-32 bg-blue-500/10 rounded-full blur-3xl"></div>
                    <h3 class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-8 flex items-center gap-3">
                        <i class="fas fa-tasks text-blue-400"></i> Milestone Checklist
                    </h3>
                    <div class="space-y-4 relative z-10">
                        <?php foreach($chapters as $num => $status): ?>
                        <div class="milestone-item <?php echo $status === 'Completed' ? 'completed' : ''; ?>">
                            <div class="flex items-center">
                                <div class="milestone-number shadow-inner border border-white/5"><?php echo $num; ?></div>
                                <span class="text-[10px] font-black uppercase tracking-widest <?php echo $status === 'Completed' ? 'text-white' : 'text-slate-400'; ?>">
                                    Chapter <?php echo $num; ?>
                                </span>
                            </div>
                            <i class="fas <?php echo $status === 'Completed' ? 'fa-check-circle text-emerald-400 text-lg drop-shadow-[0_0_8px_rgba(16,185,129,0.5)]' : 'fa-circle-notch text-slate-600'; ?>"></i>
                        </div>
                        <?php endforeach; ?>

                        <!-- FINAL PROJECT MILESTONE -->
                        <div class="milestone-item <?php echo $all_chapters_complete ? 'completed' : ''; ?> mt-6 border-t border-white/5 pt-6" style="background: <?php echo $all_chapters_complete ? 'rgba(16,185,129,0.05)' : 'rgba(255,255,255,0.01)'; ?>; border-color: <?php echo $all_chapters_complete ? 'rgba(16,185,129,0.2)' : 'rgba(255,255,255,0.03)'; ?>;">
                            <div class="flex items-center">
                                <div class="milestone-number shadow-inner border border-white/5" style="background: <?php echo $all_chapters_complete ? 'linear-gradient(135deg,#10b981,#3b82f6)' : ''; ?>; color: <?php echo $all_chapters_complete ? 'white' : ''; ?>; box-shadow: <?php echo $all_chapters_complete ? '0 0 20px rgba(16,185,129,0.5)' : ''; ?>;">
                                    <i class="fas fa-graduation-cap text-[9px]"></i>
                                </div>
                                <div>
                                    <span class="text-[10px] font-black uppercase tracking-widest <?php echo $all_chapters_complete ? 'text-white' : 'text-slate-500'; ?>">
                                        Final Project
                                    </span>
                                    <p class="text-[8px] font-bold text-slate-500 uppercase tracking-wider"><?php echo $all_chapters_complete ? 'All Chapters Combined' : 'Unlocks when Ch.1-5 done'; ?></p>
                                </div>
                            </div>
                            <?php if ($all_chapters_complete): ?>
                                <a href="../backend/advisers/download_final_project.php?group_id=<?php echo $group_id; ?>" 
                                   class="w-8 h-8 inline-flex items-center justify-center bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 hover:bg-emerald-500 hover:text-white rounded-xl transition shadow-sm" 
                                   title="Download Final Project (All Chapters)">
                                    <i class="fas fa-download text-xs"></i>
                                </a>
                            <?php else: ?>
                                <i class="fas fa-lock text-slate-700 text-sm"></i>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-8 space-y-8">
                <!-- SUBMISSIONS -->
                <div class="premium-card rounded-[2.5rem] shadow-xl overflow-hidden border border-white/5">
                    <div class="p-6 border-b border-white/5 flex items-center bg-white/5">
                        <i class="fas fa-file-upload text-blue-400 mr-3 text-xs"></i>
                        <h4 class="text-[10px] font-black uppercase text-slate-300 tracking-widest">Submission History</h4>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left">
                            <thead class="bg-white/5 text-[9px] font-black uppercase tracking-widest text-slate-500 border-b border-white/5">
                                <tr>
                                    <th class="px-6 py-4">CHAPTER</th>
                                    <th class="px-6 py-4">DATE</th>
                                    <th class="px-6 py-4 text-right">REVIEW</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/5 text-[11px] font-bold text-slate-300">
                                <?php if (mysqli_num_rows($submissions_result) > 0): ?>
                                    <?php while($sub = mysqli_fetch_assoc($submissions_result)): ?>
                                    <tr class="hover:bg-white/5 transition" id="row-<?php echo $sub['id']; ?>">
                                        <td class="px-6 py-4">
                                            <span class="text-white font-extrabold uppercase text-[11px]">Chapter <?php echo $sub['chapter_number']; ?></span>
                                        </td>
                                        <td class="px-6 py-4 text-slate-500 font-medium text-[11px]"><?php echo date('M d, Y', strtotime($sub['submitted_at'])); ?></td>
                                        <td class="px-6 py-4 text-right">
                                            <div class="flex justify-end gap-1 items-center">
                                                <a href="../uploads/submissions/<?php echo $sub['file_path']; ?>" target="_blank" class="w-8 h-8 inline-flex items-center justify-center bg-white/5 border border-white/10 text-blue-400 hover:bg-blue-600 hover:text-white rounded-xl transition shadow-sm" title="View Document">
                                                    <i class="fas fa-eye text-xs"></i>
                                                </a>
                                                <?php if($sub['status'] === 'pending'): ?>
                                                    <button type="button" onclick="approveSubmission(<?php echo $sub['id']; ?>)" class="w-8 h-8 inline-flex items-center justify-center bg-white/5 border border-white/10 text-emerald-400 hover:bg-emerald-600 hover:text-white rounded-xl transition shadow-sm" title="Approve">
                                                        <i class="fas fa-check text-xs"></i>
                                                    </button>
                                                    <button type="button" onclick="openRejectSubModal(<?php echo $sub['id']; ?>)" class="w-8 h-8 inline-flex items-center justify-center bg-white/5 border border-white/10 text-rose-400 hover:bg-rose-600 hover:text-white rounded-xl transition shadow-sm" title="Reject">
                                                        <i class="fas fa-times text-xs"></i>
                                                    </button>
                                                <?php elseif($sub['status'] === 'rejected'): ?>
                                                    <button type="button" onclick="viewReason('DECLINE FEEDBACK', 'ADVISER REMARKS', 'REASON FOR REJECTION', '<?php echo htmlspecialchars(addslashes($sub['review_notes'] ?? 'NO FEEDBACK SPECIFIED.')); ?>', '')" class="px-3 py-1 bg-white/5 border border-white/10 text-rose-400 hover:bg-rose-600 hover:text-white rounded-full text-[8px] font-black uppercase tracking-wider transition shadow-sm">
                                                        View Reason
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-[8px] text-emerald-500 uppercase tracking-wider font-black mr-2"><i class="fas fa-check-circle mr-1"></i>Approved</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="3" class="p-12 text-center text-slate-500 font-black uppercase tracking-widest italic text-[10px]">
                                            No manuscripts submitted yet
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- MEETINGS -->
                <div class="premium-card rounded-[2.5rem] shadow-xl overflow-hidden border border-white/5">
                    <div class="p-6 border-b border-white/5 flex items-center bg-white/5">
                        <i class="fas fa-handshake text-emerald-400 mr-3 text-xs"></i>
                        <h4 class="text-[10px] font-black uppercase text-slate-300 tracking-widest">Meeting History</h4>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left">
                            <thead class="bg-white/5 text-[9px] font-black uppercase tracking-widest text-slate-500 border-b border-white/5">
                                <tr>
                                    <th class="px-6 py-4">PURPOSE</th>
                                    <th class="px-6 py-4">DATE</th>
                                    <th class="px-6 py-4">STATUS</th>
                                    <th class="px-6 py-4 text-right">ACTIONS</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/5 text-[11px] font-bold text-slate-300">
                                <?php if (mysqli_num_rows($meetings_result) > 0): ?>
                                    <?php while($meet = mysqli_fetch_assoc($meetings_result)): ?>
                                    <tr class="hover:bg-white/5 transition" id="row-<?php echo $meet['id']; ?>">
                                        <td class="px-6 py-4">
                                            <p class="font-extrabold text-white uppercase text-[11px] leading-tight break-words max-w-[220px]">
                                                <?php echo htmlspecialchars($meet['agenda'] ?: 'CONSULTATION'); ?>
                                            </p>
                                        </td>
                                        <td class="px-6 py-4 text-slate-500 font-medium"><?php echo date('M d, Y', strtotime($meet['created_at'])); ?></td>
                                        <td class="px-6 py-4">
                                            <?php 
                                                $status = strtolower($meet['status']);
                                                if ($status === 'accepted' || $status === 'approved') {
                                                    $pill_class = 'bg-blue-500/10 text-blue-400 border border-blue-500/20';
                                                } elseif ($status === 'declined' || $status === 'rejected') {
                                                    $pill_class = 'bg-rose-500/10 text-rose-400 border border-rose-500/20';
                                                } else {
                                                    $pill_class = 'bg-amber-500/10 text-amber-400 border border-amber-500/20';
                                                }
                                            ?>
                                            <span class="px-3 py-1 rounded-full text-[8px] font-black uppercase <?php echo $pill_class; ?>">
                                                <?php echo $meet['status']; ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 text-right">
                                            <div class="flex justify-end gap-1 items-center">
                                                <?php if ($status === 'pending'): ?>
                                                    <button type="button" onclick="approveMeeting(<?php echo $meet['id']; ?>)" class="w-8 h-8 inline-flex items-center justify-center bg-white/5 border border-white/10 text-emerald-400 hover:bg-emerald-600 hover:text-white rounded-xl transition shadow-sm" title="Approve">
                                                        <i class="fas fa-check text-xs"></i>
                                                    </button>
                                                    <button type="button" onclick="openDeclineModal(<?php echo $meet['id']; ?>)" class="w-8 h-8 inline-flex items-center justify-center bg-white/5 border border-white/10 text-rose-400 hover:bg-rose-600 hover:text-white rounded-xl transition shadow-sm" title="Decline">
                                                        <i class="fas fa-times text-xs"></i>
                                                    </button>
                                                <?php elseif ($status === 'declined' || $status === 'rejected'): ?>
                                                    <?php 
                                                        $new_time = (!empty($meet['new_schedule'])) ? date('M d, Y | h:i A', strtotime($meet['new_schedule'])) : '';
                                                        $decline_reason = !empty($meet['decline_reason']) ? $meet['decline_reason'] : 'NO FEEDBACK SPECIFIED.';
                                                    ?>
                                                    <button type="button" onclick="viewReason('DECLINE FEEDBACK', 'ADVISER REMARKS', 'REASON FOR REJECTION', '<?php echo htmlspecialchars(addslashes($decline_reason)); ?>', '<?php echo $new_time; ?>')" class="px-3 py-1 bg-white/5 border border-white/10 text-rose-400 hover:bg-rose-600 hover:text-white rounded-full text-[8px] font-black uppercase tracking-wider transition shadow-sm">
                                                        View Reason
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-[8px] text-slate-500 uppercase tracking-wider font-black mr-2">Accepted</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="p-12 text-center text-slate-500 font-black uppercase tracking-widest italic text-[10px]">
                                            No meeting requests found
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </main>
    
    
    <!-- SETTINGS DRAWER & MODALS -->
    <div id="drawer-overlay" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-[300]" onclick="closeSettingsDrawer()"></div>
    
    <div id="settings-drawer" class="fixed top-0 right-0 h-full w-80 bg-[#030712]/98 backdrop-blur-3xl z-[301] shadow-2xl border-l border-white/5 flex flex-col transform translate-x-full transition-transform duration-300">
        <div class="p-8 border-b border-white/5 flex justify-between items-center bg-white/5">
            <div><h2 class="text-lg font-black uppercase text-white leading-none tracking-tight">Settings</h2><p class="text-[9px] font-bold text-emerald-400 uppercase tracking-widest mt-1">Privacy & Control</p></div>
            <button onclick="closeSettingsDrawer()" class="w-10 h-10 rounded-xl bg-white/5 text-slate-400 hover:text-red-400 transition"><i class="fas fa-times"></i></button>
        </div>
        <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4">
            <div class="bg-white/5 rounded-[1.5rem] border border-white/5 overflow-hidden">
                <button onclick="toggleSecurityMenu()" class="w-full flex items-center justify-between p-5 hover:bg-white/5 transition group text-left">
                    <div class="flex items-center gap-4">
                        <div class="w-10 h-10 rounded-xl bg-black/40 text-emerald-400 flex items-center justify-center shadow-sm group-hover:bg-emerald-600 group-hover:text-white transition-all"><i class="fas fa-history text-xs"></i></div>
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
                <div class="flex items-center gap-4">
                    <div class="w-10 h-10 rounded-xl bg-black/40 text-emerald-400 flex items-center justify-center shadow-sm group-hover:bg-emerald-600 group-hover:text-white transition-all"><i class="fas fa-user-circle"></i></div>
                    <div><p class="text-[11px] font-black uppercase text-slate-200 leading-none">Profile & Details</p><p class="text-[9px] font-bold text-slate-400 uppercase mt-1">Master Information</p></div>
                </div>
                <i class="fas fa-chevron-right text-slate-500 text-xs"></i>
            </button>
        </div>
    </div>

    <div id="logins-modal" class="fixed inset-0 bg-black/80 backdrop-blur-xl hidden z-[500] items-center justify-center p-6">
        <div id="logins-content" class="bg-gradient-to-b from-slate-900 to-black w-full max-w-md rounded-[2.5rem] border border-white/10 shadow-2xl transform scale-95 opacity-0 overflow-hidden">
            <div class="p-8 border-b bg-white/5 border-white/5 flex justify-between items-center text-white font-black uppercase">
                <h3>Login Activity</h3>
                <button onclick="closeLoginsModal()" class="text-slate-400 hover:text-red-400 transition">X</button>
            </div>
            <div class="p-8 space-y-4 max-h-[400px] overflow-y-auto custom-scrollbar">
                <?php if ($logins_q && mysqli_num_rows($logins_q) > 0): ?>
                    <?php mysqli_data_seek($logins_q, 0); while($log = mysqli_fetch_assoc($logins_q)): ?>
                        <div class="p-4 bg-white/5 border border-white/5 rounded-2xl flex items-center gap-3">
                            <div class="w-8 h-8 rounded-full bg-blue-500/10 text-blue-400 flex items-center justify-center">
                                <i class="fas fa-sign-in-alt text-xs"></i>
                            </div>
                            <span class="text-[10px] font-bold text-slate-300">
                                <?php echo date('M d, Y | g:i A', strtotime($log['login_time'])); ?>
                            </span>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p class="text-center py-6 text-slate-500 text-[10px] font-bold uppercase italic">No history logs mapped.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div id="profile-modal" class="fixed inset-0 bg-black/80 backdrop-blur-xl hidden z-[500] items-center justify-center p-6">
        <div id="profile-content" class="bg-gradient-to-b from-slate-900 to-black w-full max-w-md rounded-[3rem] border border-white/10 shadow-2xl overflow-hidden transform transition-all scale-95 opacity-0">
            <div class="h-32 bg-emerald-600/20 relative"><button onclick="closeProfileModal()" class="absolute top-6 right-6 w-8 h-8 rounded-full bg-white/10 text-white hover:bg-white/20 transition"><i class="fas fa-times text-xs"></i></button></div>
            <div class="px-8 pb-10 -mt-12 relative text-center">
                <div class="w-24 h-24 bg-slate-950 rounded-[2rem] border-4 border-slate-900 shadow-xl mx-auto flex items-center justify-center text-3xl text-emerald-400 mb-4"><i class="fas fa-user-shield"></i></div>
                <h3 class="text-xl font-black text-white uppercase tracking-tight"><?php echo htmlspecialchars($adviser_data['full_name'] ?? 'Faculty Mentor'); ?></h3>
                <p class="text-[9px] font-black text-emerald-400 uppercase tracking-widest mb-8">Faculty Adviser Profile</p>
                <div class="space-y-3 text-left">
                    <div class="p-5 rounded-3xl bg-white/5 border border-white/5 flex items-center justify-between"><div><p class="text-[8px] font-black text-slate-500 uppercase tracking-widest mb-1">Authenticated Username</p><p class="text-sm font-bold text-slate-300">@<?php echo htmlspecialchars($adviser_data['username']); ?></p></div><i class="fas fa-id-card text-slate-700"></i></div>
                    <div class="p-5 rounded-3xl bg-white/5 border border-white/5 flex items-center justify-between"><div><p class="text-[8px] font-black text-slate-500 uppercase tracking-widest mb-1">Primary Email Address</p><p class="text-sm font-bold text-slate-300"><?php echo htmlspecialchars($adviser_data['email']); ?></p></div><i class="fas fa-envelope text-slate-700"></i></div>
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

    <!-- REASON MODAL (DARK THEME) -->
    <div id="reasonModal" class="fixed inset-0 bg-black/80 backdrop-blur-xl hidden z-[500] items-center justify-center p-6">
        <div class="bg-gradient-to-b from-slate-900 to-black w-full max-w-md rounded-[2.5rem] border border-white/10 shadow-2xl overflow-hidden transform transition-all scale-100">
            <div class="p-8 border-b bg-white/5 border-white/5 flex justify-between items-center text-white font-black uppercase">
                <div class="space-y-1">
                    <h3 id="modalMainHeading" class="text-white flex items-center gap-2 tracking-tight">DECLINE FEEDBACK</h3>
                    <p id="modalSubHeading" class="text-[10px] font-black text-rose-500 uppercase tracking-widest">ADVISER REMARKS</p>
                </div>
                <button type="button" onclick="closeReasonModal()" class="text-slate-400 hover:text-rose-400 transition"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-8 space-y-6">
                <div class="space-y-2.5">
                    <label id="contentBlockLabel" class="text-[9px] font-bold text-slate-400 uppercase tracking-widest block ml-1">REASON FOR REJECTION</label>
                    <div class="p-5 bg-white/5 border border-white/5 rounded-[1.25rem] min-h-[76px] flex items-center justify-start shadow-sm">
                        <p id="reasonModalContent" class="text-xs font-medium text-slate-300 leading-relaxed uppercase tracking-wide"></p>
                    </div>
                </div>
                <div id="rescheduleBlock" class="space-y-2.5 hidden">
                    <label class="text-[9px] font-bold text-slate-400 uppercase tracking-widest block ml-1">SUGGESTED NEW SCHEDULE</label>
                    <div class="p-4 bg-blue-500/10 border border-blue-500/20 rounded-[1.25rem] flex items-center gap-3 shadow-sm">
                        <div class="w-8 h-8 bg-blue-500/20 rounded-xl flex items-center justify-center shrink-0">
                            <i class="fas fa-calendar-alt text-blue-400 text-xs"></i>
                        </div>
                        <p id="rescheduleModalContent" class="text-xs font-black text-blue-400 uppercase tracking-wider"></p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- DECLINE MODAL (DARK THEME) -->
    <div id="declineModal" class="fixed inset-0 bg-black/80 backdrop-blur-xl hidden z-[500] items-center justify-center p-6">
        <div class="bg-gradient-to-b from-slate-900 to-black w-full max-w-md rounded-[2.5rem] border border-white/10 shadow-2xl overflow-hidden transform transition-all scale-100">
            <div class="p-8 border-b bg-white/5 border-white/5 flex justify-between items-center text-white font-black uppercase">
                <h3 class="flex items-center gap-2"><i class="fas fa-calendar-times text-rose-500"></i> Decline & Reschedule</h3>
                <button type="button" onclick="closeDeclineModal()" class="text-slate-400 hover:text-rose-400 transition"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-8">
                <form id="declineForm" class="space-y-6">
                    <input type="hidden" name="meeting_id" id="modal_meeting_id">
                    <input type="hidden" name="action" value="decline">
                    <div>
                        <label class="text-[9px] font-black text-slate-400 uppercase tracking-widest block mb-2">Reason for Declining</label>
                        <textarea name="decline_reason" id="decline_reason" required class="w-full bg-white/5 border border-white/10 rounded-2xl p-4 text-[11px] font-bold text-white focus:ring-2 focus:ring-rose-500 outline-none transition" rows="3" placeholder="Explain why you cannot make it..."></textarea>
                    </div>
                    <div>
                        <label class="text-[9px] font-black text-slate-400 uppercase tracking-widest block mb-2">Suggest New Date & Time</label>
                        <input type="datetime-local" name="new_schedule" id="new_schedule" required class="w-full bg-white/5 border border-white/10 rounded-2xl p-4 text-[11px] font-bold text-white focus:ring-2 focus:ring-blue-500 outline-none transition [color-scheme:dark]">
                    </div>
                    <button type="submit" class="w-full bg-gradient-to-r from-rose-500 to-red-600 text-white py-4 rounded-2xl text-[10px] font-black uppercase tracking-widest hover:from-rose-400 hover:to-red-500 transition shadow-lg shadow-rose-500/25">Confirm Rejection</button>
                </form>
            </div>
        </div>
    </div>

    <!-- REJECT SUBMISSION MODAL (DARK THEME) -->
    <div id="rejectSubModal" class="fixed inset-0 bg-black/80 backdrop-blur-xl hidden z-[500] items-center justify-center p-6">
        <div class="bg-gradient-to-b from-slate-900 to-black w-full max-w-md rounded-[2.5rem] border border-white/10 shadow-2xl overflow-hidden transform transition-all scale-100">
            <div class="p-8 border-b bg-white/5 border-white/5 flex justify-between items-center text-white font-black uppercase">
                <h3 class="flex items-center gap-2"><i class="fas fa-file-excel text-rose-500"></i> Reject Chapter</h3>
                <button type="button" onclick="closeRejectSubModal()" class="text-slate-400 hover:text-rose-400 transition"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-8">
                <form id="rejectSubForm" class="space-y-6">
                    <input type="hidden" name="submission_id" id="modal_sub_id">
                    <input type="hidden" name="action" value="reject">
                    <div>
                        <label class="text-[9px] font-black text-slate-400 uppercase tracking-widest block mb-2">Reason for Rejection</label>
                        <textarea name="reject_reason" required class="w-full bg-white/5 border border-white/10 rounded-2xl p-4 text-[11px] font-bold text-white focus:ring-2 focus:ring-rose-500 outline-none transition" rows="4" placeholder="What needs to be improved in this chapter?"></textarea>
                    </div>
                    <button type="submit" class="w-full bg-gradient-to-r from-rose-500 to-red-600 text-white py-4 rounded-2xl text-[10px] font-black uppercase tracking-widest hover:from-rose-400 hover:to-red-500 transition shadow-lg shadow-rose-500/25">Submit Rejection</button>
                </form>
            </div>
        </div>
    </div>


    <?php include '../components/custom_confirm.php'; ?>

    <script>
        function handleNotifClick() { 
            if(document.getElementById('settings-popover')) document.getElementById('settings-popover').classList.add('hidden');
            document.getElementById('notif-dropdown').classList.toggle('hidden'); 
            const badge = document.getElementById('notif-count'); 
            if(badge) {
                badge.style.display = 'none'; 
                fetch('?action=clear_reg_notifications')
                .then(res => res.json())
                .catch(err => console.error("Notification sync error:", err));
            } 
        }

        function toggleSettingsDropdown() { 
            if(document.getElementById('notif-dropdown')) document.getElementById('notif-dropdown').classList.add('hidden');
            const popover = document.getElementById('settings-popover');
            if(popover) popover.classList.toggle('hidden'); 
        }

        window.onclick = function(e) { 
            if (!e.target.closest('.nav-icon-container') && !e.target.closest('#notif-dropdown') && !e.target.closest('#settings-popover')) { 
                if(document.getElementById('notif-dropdown')) document.getElementById('notif-dropdown').classList.add('hidden'); 
                if(document.getElementById('settings-popover')) document.getElementById('settings-popover').classList.add('hidden');
            } 
        }

        function showToast(message, type = 'success') {
            const toast = document.getElementById('toast-container');
            const icon = document.getElementById('toast-icon');
            const msgEl = document.getElementById('toast-message');
            
            if(toast && msgEl) {
                msgEl.innerText = message;
                
                if (type === 'success') {
                    toast.firstElementChild.classList.remove('border-rose-500/20');
                    toast.firstElementChild.classList.add('border-emerald-500/20');
                    icon.parentElement.classList.remove('bg-rose-500');
                    icon.parentElement.classList.add('bg-emerald-500');
                    icon.className = 'fas fa-check text-xs text-white';
                } else {
                    toast.firstElementChild.classList.remove('border-emerald-500/20');
                    toast.firstElementChild.classList.add('border-rose-500/20');
                    icon.parentElement.classList.remove('bg-emerald-500');
                    icon.parentElement.classList.add('bg-rose-500');
                    icon.className = 'fas fa-times text-xs text-white';
                }

                toast.classList.remove('-translate-y-20', 'opacity-0'); 
                toast.classList.add('translate-y-0', 'opacity-100');
                
                setTimeout(() => { 
                    toast.classList.add('-translate-y-20', 'opacity-0'); 
                    toast.classList.remove('translate-y-0', 'opacity-100'); 
                }, 3000);
            }
        }

        function viewReason(mainHeading, subHeading, sectionLabel, reasonText, newSchedule) {
            document.getElementById('modalMainHeading').innerText = mainHeading;
            document.getElementById('modalSubHeading').innerText = subHeading;
            document.getElementById('contentBlockLabel').innerText = sectionLabel;
            document.getElementById('reasonModalContent').innerText = reasonText;
            
            const rescheduleBlock = document.getElementById('rescheduleBlock');
            if(newSchedule && newSchedule.trim() !== '') {
                document.getElementById('rescheduleModalContent').innerText = newSchedule;
                rescheduleBlock.classList.remove('hidden');
            } else {
                rescheduleBlock.classList.add('hidden');
            }
            
            const modal = document.getElementById('reasonModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeReasonModal() {
            const modal = document.getElementById('reasonModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        // --- SUBMISSION ACTIONS ---
        function approveSubmission(id) {
            showCustomConfirm('Approve Submission', 'Are you sure you want to approve this chapter?', 'success', 'APPROVE', async () => {
                try {
                    const response = await fetch(`../backend/groups/process_submission.php?id=${id}&action=approve`);
                    if (response.ok) {
                        showToast("Submission Approved!");
                        setTimeout(() => location.reload(), 1000);
                    }
                } catch (error) { console.error(error); }
            });
        }

        function openRejectSubModal(id) {
            document.getElementById('modal_sub_id').value = id;
            const modal = document.getElementById('rejectSubModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeRejectSubModal() {
            const modal = document.getElementById('rejectSubModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        document.getElementById('rejectSubForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            try {
                const response = await fetch('../backend/groups/process_submission.php', { method: 'POST', body: formData });
                if (response.ok) {
                    closeRejectSubModal();
                    showToast("Submission Rejected.", "error");
                    setTimeout(() => location.reload(), 1000);
                }
            } catch (error) { console.error(error); }
        });

        // --- MEETING ACTIONS ---
        function approveMeeting(id) {
            showCustomConfirm('Approve Meeting', 'Are you sure you want to approve this meeting request?', 'success', 'APPROVE', async () => {
                try {
                    const response = await fetch(`../backend/groups/process_meeting.php?id=${id}&action=approve`);
                    if (response.ok) {
                        showToast("Meeting Approved Successfully!");
                        setTimeout(() => location.reload(), 1000);
                    }
                } catch (error) { console.error(error); }
            });
        }

        function openDeclineModal(id) {
            document.getElementById('modal_meeting_id').value = id;
            const modal = document.getElementById('declineModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeDeclineModal() {
            const modal = document.getElementById('declineModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        document.getElementById('declineForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            try {
                const response = await fetch('../backend/groups/process_meeting.php', { method: 'POST', body: formData });
                if (response.ok) {
                    closeDeclineModal();
                    showToast("Meeting Declined.", "error");
                    setTimeout(() => location.reload(), 1000);
                }
            } catch (error) { console.error(error); }
        });
    </script>
<?php include('chat_widget.php'); ?>
</body>
</html>
