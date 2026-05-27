<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
include('../backend/db_config.php');

$search = isset($_GET['search']) ? mysqli_real_escape_string($conn, $_GET['search']) : '';
$tab = isset($_GET['tab']) ? $_GET['tab'] : 'all';
$year = isset($_GET['year']) ? mysqli_real_escape_string($conn, $_GET['year']) : 'all';
$adviser = isset($_GET['adviser']) ? mysqli_real_escape_string($conn, $_GET['adviser']) : 'all';

// Catch the highlight ID from the URL redirect
$highlight_id = isset($_GET['highlight']) ? $_GET['highlight'] : null;

// Start Base Query
$query = "SELECT * FROM capstone_archive WHERE 1=1";

// Sequential Search Logic: Matches characters from the START of the title
if (!empty($search)) {
    $query .= " AND title LIKE '$search%'"; 
}

// Filter classification tabs
if ($tab == 'best') { 
    $query .= " AND category = 'best'"; 
} elseif ($tab == 'regular') { 
    $query .= " AND category = 'regular'"; 
}

// Filter dynamic select academic years
if ($year !== 'all') {
    $query .= " AND year = '$year'";
}

// Filter dynamic select registered advisers
if ($adviser !== 'all') {
    $query .= " AND adviser = '$adviser'";
}

// ORDER BY id DESC ensures most recently uploaded items are at the top
$query .= " ORDER BY id DESC"; 

$res = mysqli_query($conn, $query);

if (mysqli_num_rows($res) > 0) {
    while ($row = mysqli_fetch_assoc($res)) {
        $row_id = $row['id'];
        $displayYear = htmlspecialchars($row['year']); 
        
        // Highlight logic matching your premium system setup
        $highlight_class = ($highlight_id == $row_id) ? 'bg-emerald-500/10 border-l-4 border-emerald-500' : 'hover:bg-white/5';

        // Category Badge styling synced with the system colors
        $catStyle = "bg-emerald-500/10 text-emerald-400 border border-emerald-500/20";
        $catLabel = "Standard Project";
        if ($row['category'] == 'best') {
            $catStyle = "bg-amber-500/10 text-amber-400 border border-amber-500/20"; 
            $catLabel = "🏆 Best Project";
        }

        // --- FIXED: AUTO PATH RESOLVER TO PREVENT 404 NOT FOUND ---
        $db_path = $row['file_path'];
        
        if (strpos($db_path, '../') === 0) {
            $filePath = htmlspecialchars($db_path);
        } elseif (strpos($db_path, 'uploads/') === 0) {
            $filePath = '../' . htmlspecialchars($db_path);
        } else {
            $filePath = '../uploads/archive/' . htmlspecialchars($db_path);
        }

        // --- FILE VIEWER ---
        $fileName = basename($row['file_path']); 
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $base_path = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/');
        $fileUrl = $base_path . '/uploads/archive/' . rawurlencode($fileName);

        echo '
        <tr id="row-' . $row_id . '" class="transition-all duration-300 border-b border-white/5 ' . $highlight_class . '">
            <td class="px-10 py-6">
                <span class="font-extrabold text-white uppercase text-xs block mb-1">' . htmlspecialchars($row['title']) . '</span>
            </td>
            
            <td class="px-10 py-6 text-center text-xs font-bold text-slate-300 uppercase">' . (!empty($row['adviser']) ? strtoupper(htmlspecialchars($row['adviser'])) : 'NO ADVISER ASSIGNED') . '</td>
            
            <td class="px-10 py-6 text-center text-xs font-bold text-slate-400">' . $displayYear . '</td>
            
            <td class="px-10 py-6 text-center">
                <span class="px-3 py-1.5 inline-block rounded-xl text-[8px] font-black uppercase tracking-wider ' . $catStyle . '">
                    ' . $catLabel . '
                </span>
            </td>
            
            <td class="px-10 py-6 text-center">
                <div class="inline-flex items-center justify-center gap-3">
                    <button onclick="openFileViewer(\'' . $fileUrl . '\', \'' . htmlspecialchars(addslashes($row['title'])) . '\', \'' . $extension . '\')" 
                            class="icon-tooltip w-10 h-10 inline-flex items-center justify-center bg-white/5 border border-white/10 text-emerald-400 hover:bg-emerald-600 hover:text-white rounded-xl transition table-btn-glow shadow-sm"
                            data-tip="VIEW REPOSITORY FILE">
                        <i class="fas fa-eye text-xs"></i>
                    </button>

                    <a href="' . $filePath . '" 
                       download="' . htmlspecialchars($row['title']) . '" 
                       class="w-10 h-10 inline-flex items-center justify-center bg-white/5 border border-white/10 text-blue-400 hover:bg-blue-600 hover:text-white rounded-xl transition shadow-sm"
                       title="Download File">
                        <i class="fas fa-download text-xs"></i>
                    </a>
                    
                    <button onclick="confirmDelete(' . $row_id . ')" 
                            class="w-10 h-10 inline-flex items-center justify-center bg-white/5 border border-white/10 text-red-400 hover:bg-red-600 hover:text-white rounded-xl transition shadow-sm"
                            title="Remove Entry">
                        <i class="fas fa-trash text-xs"></i>
                    </button>
                </div>
            </td>
        </tr>';
    }
} else {
    echo '<tr><td colspan="5" class="px-10 py-20 text-center text-slate-500 uppercase text-[10px] font-black italic tracking-widest">No matching assets logged in terminal node.</td></tr>';
}
?>