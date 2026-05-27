<?php
// Ensure db connection is active
if (!isset($conn)) {
    include_once(__DIR__ . '/../backend/db_config.php');
}

// Session Check
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}

// Only render if logged in as admin
if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'admin') {
    $admin_id = $_SESSION['user_id'];
?>
    <!-- FLOATING CHAT TRIGGER BUBBLE -->
    <div id="admin-chat-widget-bubble" onclick="toggleAdminChatWidget()" class="fixed bottom-4 right-4 w-12 h-12 rounded-full bg-gradient-to-tr from-emerald-600 to-teal-500 shadow-2xl flex items-center justify-center cursor-pointer hover:scale-110 active:scale-95 transition-all z-[9999] border border-white/20">
        <div class="relative w-full h-full flex items-center justify-center">
            <!-- Chat icon inside the bubble -->
            <i class="fas fa-comment-dots text-white text-lg"></i>
            <!-- Active/Online status indicator dot -->
            <span class="absolute bottom-0 right-0 w-3.5 h-3.5 bg-emerald-500 border-2 border-slate-950 rounded-full"></span>
            <!-- Unread badge (sum of all unread messages from advisers) -->
            <span id="admin-widget-unread-badge" class="hidden absolute -top-1.5 -right-1.5 min-w-[20px] h-[20px] bg-rose-600 text-white text-[10px] font-black rounded-full flex items-center justify-center shadow-lg border border-white/20">0</span>
        </div>
    </div>

    <!-- FLOATING CHAT WINDOW -->
    <div id="admin-chat-widget-window" class="fixed bottom-0 right-20 w-[320px] h-[400px] premium-card rounded-t-2xl rounded-b-none shadow-2xl border border-white/10 border-b-0 bg-slate-950/95 backdrop-blur-3xl hidden flex-col overflow-hidden z-[9999] animate-scale-in">
        
        <!-- STATE 1: ADVISERS LIST VIEW -->
        <div id="admin-widget-list-view" class="flex flex-col h-full">
            <!-- Header -->
            <div class="p-3 border-b border-white/5 bg-white/5 flex justify-between items-center shrink-0">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-xl bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 flex items-center justify-center font-black text-xs shadow-md">
                        MC
                    </div>
                    <div>
                        <h3 class="text-xs font-black text-white uppercase tracking-wide">Mentors List</h3>
                        <p class="text-[8px] text-emerald-400 font-bold uppercase tracking-widest mt-0.5 flex items-center gap-1">
                            <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse"></span> Select to chat
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <button onclick="toggleAdminChatWidget()" class="w-7 h-7 rounded-lg bg-white/5 text-slate-400 hover:text-white transition flex items-center justify-center"><i class="fas fa-minus text-[10px]"></i></button>
                </div>
            </div>

            <!-- Search Area -->
            <div class="p-2 border-b border-white/5 bg-black/20 shrink-0">
                <div class="relative">
                    <input type="text" id="admin-widget-search" oninput="filterAdminWidgetAdvisers()" placeholder="Search adviser..." class="w-full pl-8 pr-3 py-2 bg-black/40 border border-white/5 text-white rounded-xl outline-none focus:border-emerald-500 transition text-[10px] font-bold">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-500 text-[10px]"></i>
                </div>
            </div>

            <!-- Advisers Container -->
            <div id="admin-widget-adviser-list" class="flex-1 overflow-y-auto p-2 space-y-1 custom-scrollbar bg-black/10">
                <?php
                // Fetch advisers
                $widget_advs_q = mysqli_query($conn, "SELECT id, username, full_name FROM adviser ORDER BY full_name ASC");
                if (mysqli_num_rows($widget_advs_q) > 0) {
                    while ($row = mysqli_fetch_assoc($widget_advs_q)) {
                        $adv_id = $row['id'];
                        $adv_name = $row['full_name'];
                        $initials = strtoupper(substr($adv_name, 0, 2));
                        ?>
                        <button onclick="selectAdminWidgetAdviser(<?php echo $adv_id; ?>, '<?php echo addslashes($adv_name); ?>')" class="admin-widget-adviser-item w-full flex items-center gap-3 p-2 rounded-xl hover:bg-white/5 transition-all text-left border border-transparent group">
                            <div class="w-8 h-8 rounded-xl bg-emerald-500/10 text-emerald-400 font-black flex items-center justify-center text-[10px] group-hover:bg-emerald-600 group-hover:text-white transition-all shadow-inner shrink-0">
                                <?php echo $initials; ?>
                            </div>
                            <div class="flex-1 min-w-0">
                                <h4 class="text-[10px] font-black text-slate-200 truncate uppercase tracking-wide"><?php echo htmlspecialchars($adv_name); ?></h4>
                                <p class="text-[8px] text-slate-500 truncate font-bold">@<?php echo htmlspecialchars($row['username']); ?></p>
                            </div>
                            <span id="admin-widget-badge-<?php echo $adv_id; ?>" class="hidden min-w-[14px] h-[14px] bg-emerald-500 text-slate-950 font-black text-[7px] rounded-full flex items-center justify-center shadow-lg">0</span>
                        </button>
                        <?php
                    }
                } else {
                    echo '<div class="text-center text-slate-500 text-[8px] py-10 font-bold uppercase italic tracking-wider">No advisers found</div>';
                }
                ?>
            </div>
        </div>

        <!-- STATE 2: ACTIVE CONVERSATION VIEW -->
        <div id="admin-widget-chat-view" class="hidden flex-col h-full">
            <!-- Header -->
            <div class="p-3 border-b border-white/5 bg-white/5 flex justify-between items-center shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <button onclick="backToWidgetAdvisers()" class="w-7 h-7 rounded-lg bg-white/5 text-slate-400 hover:text-white transition flex items-center justify-center shrink-0"><i class="fas fa-chevron-left text-[10px]"></i></button>
                    <div class="w-8 h-8 rounded-xl bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 flex items-center justify-center font-black text-xs shadow-md shrink-0" id="admin-widget-chat-avatar">
                        --
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-xs font-black text-white uppercase tracking-wide truncate max-w-[130px]" id="admin-widget-chat-name">--</h3>
                        <p id="admin-widget-chat-status" class="text-[8px] text-slate-500 font-bold uppercase tracking-widest mt-0.5 flex items-center gap-1">
                            <span id="admin-widget-chat-status-dot" class="w-1.5 h-1.5 bg-slate-500 rounded-full"></span> <span id="admin-widget-chat-status-text">Offline</span>
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button onclick="toggleAdminChatWidget()" class="w-7 h-7 rounded-lg bg-white/5 text-slate-400 hover:text-white transition flex items-center justify-center"><i class="fas fa-minus text-[10px]"></i></button>
                </div>
            </div>

            <!-- Feed -->
            <div id="admin-widget-message-feed" class="flex-1 overflow-y-auto p-3 space-y-2.5 custom-scrollbar bg-black/10">
                <!-- Dynamic messages list -->
            </div>

            <!-- Input Form -->
            <form onsubmit="sendAdminWidgetMessage(event)" class="p-3 border-t border-white/5 bg-white/5 flex gap-2 items-center shrink-0">
                <input type="text" id="admin-widget-chat-input" placeholder="Type a message..." required autocomplete="off" class="flex-1 px-4 py-2.5 bg-black/40 border border-white/5 text-white rounded-xl outline-none focus:border-emerald-500 transition text-[11px] font-bold">
                <button type="submit" class="w-9 h-9 bg-gradient-to-r from-emerald-600 to-teal-500 text-white rounded-xl flex items-center justify-center shadow-lg hover:brightness-110 active:scale-95 transition-all shrink-0">
                    <i class="fas fa-paper-plane text-xs"></i>
                </button>
            </form>
        </div>

    </div>

    <!-- WIDGET JS LOGIC -->
    <script>
        (function() {
            let widgetIsOpen = false;
            let activeAdviserId = null;
            let activeAdviserName = "";
            let widgetPollInterval = null;
            let unreadPollInterval = null;
            let onlineStatusInterval = null;

            // --- HEARTBEAT: Signal this admin is active ---
            function sendHeartbeat() {
                fetch('../backend/chat/heartbeat.php').catch(() => {});
            }
            sendHeartbeat();
            setInterval(sendHeartbeat, 30000);

            // --- CHECK ADVISER ONLINE STATUS ---
            function checkAdviserOnlineStatus(adviserId) {
                if (!adviserId) return;
                fetch(`../backend/chat/check_online_status.php?user_id=${adviserId}&role=adviser`)
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        updateChatStatusUI(data.is_online);
                    }
                })
                .catch(() => {});
            }

            function updateChatStatusUI(isOnline) {
                const dot = document.getElementById('admin-widget-chat-status-dot');
                const text = document.getElementById('admin-widget-chat-status-text');
                const p = document.getElementById('admin-widget-chat-status');

                if (isOnline) {
                    if (dot) { dot.className = 'w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse'; }
                    if (text) { text.innerText = 'Active now'; }
                    if (p) { p.className = 'text-[8px] text-emerald-400 font-bold uppercase tracking-widest mt-0.5 flex items-center gap-1'; }
                } else {
                    if (dot) { dot.className = 'w-1.5 h-1.5 bg-slate-500 rounded-full'; }
                    if (text) { text.innerText = 'Offline'; }
                    if (p) { p.className = 'text-[8px] text-slate-500 font-bold uppercase tracking-widest mt-0.5 flex items-center gap-1'; }
                }
            }

            // --- CHECK ALL ADVISERS STATUS (for list view dots) ---
            function checkAllAdvisersStatus() {
                const items = document.querySelectorAll('.admin-widget-adviser-item');
                items.forEach(item => {
                    const match = item.getAttribute('onclick').match(/selectAdminWidgetAdviser\((\d+)/);
                    if (match) {
                        const id = parseInt(match[1]);
                        fetch(`../backend/chat/check_online_status.php?user_id=${id}&role=adviser`)
                        .then(res => res.json())
                        .then(data => {
                            if (data.status === 'success') {
                                // Find or create status dot in the adviser item
                                let statusDot = item.querySelector('.adviser-status-dot');
                                if (!statusDot) {
                                    const avatar = item.querySelector('div');
                                    if (avatar) {
                                        avatar.style.position = 'relative';
                                        statusDot = document.createElement('span');
                                        statusDot.className = 'adviser-status-dot absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 rounded-full border-2 border-slate-950';
                                        avatar.appendChild(statusDot);
                                    }
                                }
                                if (statusDot) {
                                    if (data.is_online) {
                                        statusDot.classList.remove('bg-slate-500');
                                        statusDot.classList.add('bg-emerald-500');
                                    } else {
                                        statusDot.classList.remove('bg-emerald-500');
                                        statusDot.classList.add('bg-slate-500');
                                    }
                                }
                            }
                        })
                        .catch(() => {});
                    }
                });
            }

            checkAllAdvisersStatus();
            setInterval(checkAllAdvisersStatus, 15000);

            window.toggleAdminChatWidget = function() {
                const windowEl = document.getElementById('admin-chat-widget-window');
                widgetIsOpen = !widgetIsOpen;
                
                if (widgetIsOpen) {
                    windowEl.classList.remove('hidden');
                    windowEl.classList.add('flex');
                    
                    if (activeAdviserId) {
                        // Restore active conversation view
                        loadAdminWidgetMessages();
                        if (widgetPollInterval) clearInterval(widgetPollInterval);
                        widgetPollInterval = setInterval(loadAdminWidgetMessages, 3000);
                        document.getElementById('admin-widget-chat-input').focus();
                    } else {
                        // Go to list view
                        backToWidgetAdvisers();
                    }
                } else {
                    windowEl.classList.add('hidden');
                    windowEl.classList.remove('flex');
                    if (widgetPollInterval) {
                        clearInterval(widgetPollInterval);
                        widgetPollInterval = null;
                    }
                    pollAdminWidgetUnread();
                }
            };

            window.filterAdminWidgetAdvisers = function() {
                const query = document.getElementById('admin-widget-search').value.toLowerCase();
                const items = document.querySelectorAll('.admin-widget-adviser-item');
                
                items.forEach(item => {
                    const name = item.querySelector('h4').innerText.toLowerCase();
                    const username = item.querySelector('p').innerText.toLowerCase();
                    if (name.includes(query) || username.includes(query)) {
                        item.style.display = 'flex';
                    } else {
                        item.style.display = 'none';
                    }
                });
            };

            window.selectAdminWidgetAdviser = function(id, name) {
                activeAdviserId = id;
                activeAdviserName = name;

                // Update UI elements in active view
                document.getElementById('admin-widget-chat-name').innerText = name;
                document.getElementById('admin-widget-chat-avatar').innerText = name.substring(0, 2).toUpperCase();

                // Switch states
                document.getElementById('admin-widget-list-view').style.display = 'none';
                document.getElementById('admin-widget-chat-view').style.display = 'flex';
                document.getElementById('admin-widget-chat-view').classList.remove('hidden');

                // Load messages
                loadAdminWidgetMessages();
                
                if (widgetPollInterval) clearInterval(widgetPollInterval);
                widgetPollInterval = setInterval(loadAdminWidgetMessages, 3000);

                // Check this adviser's online status immediately
                checkAdviserOnlineStatus(id);
                if (onlineStatusInterval) clearInterval(onlineStatusInterval);
                onlineStatusInterval = setInterval(() => checkAdviserOnlineStatus(activeAdviserId), 15000);

                // Focus input
                setTimeout(() => {
                    document.getElementById('admin-widget-chat-input').focus();
                }, 50);

                // Clear specific badge locally instantly
                const badge = document.getElementById(`admin-widget-badge-${id}`);
                if (badge) {
                    badge.classList.add('hidden');
                    badge.innerText = '0';
                }
                pollAdminWidgetUnread();
            };

            window.backToWidgetAdvisers = function() {
                activeAdviserId = null;
                activeAdviserName = "";
                
                if (widgetPollInterval) {
                    clearInterval(widgetPollInterval);
                    widgetPollInterval = null;
                }
                if (onlineStatusInterval) {
                    clearInterval(onlineStatusInterval);
                    onlineStatusInterval = null;
                }

                // Switch states
                document.getElementById('admin-widget-chat-view').style.display = 'none';
                document.getElementById('admin-widget-chat-view').classList.add('hidden');
                document.getElementById('admin-widget-list-view').style.display = 'flex';

                // Repoll unread badges and adviser statuses
                pollAdminWidgetUnread();
                checkAllAdvisersStatus();
            };

            function loadAdminWidgetMessages() {
                if (!activeAdviserId) return;
                
                fetch(`../backend/chat/get_messages.php?other_id=${activeAdviserId}&other_role=adviser`)
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success' && activeAdviserId) {
                        const feed = document.getElementById('admin-widget-message-feed');
                        const wasAtBottom = feed.scrollHeight - feed.clientHeight <= feed.scrollTop + 100;
                        
                        let html = "";
                        data.messages.forEach(msg => {
                            const isMe = (msg.sender_role === 'admin');
                            const bubbleClass = isMe 
                                ? "bg-emerald-600 text-white rounded-tr-none ml-auto" 
                                : "bg-white/5 text-slate-200 rounded-tl-none mr-auto border border-white/5";
                            
                            const time = new Date(msg.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                            
                            html += `
                                <div class="flex ${isMe ? 'justify-end' : 'justify-start'} w-full animate-scale-in">
                                    <div class="max-w-[75%] p-3 rounded-xl shadow-md ${bubbleClass} text-[11px] font-bold leading-relaxed break-words">
                                        <p>${msg.message}</p>
                                        <span class="block text-[7px] text-slate-400 mt-1.5 text-right uppercase font-black tracking-wider">${time}</span>
                                    </div>
                                </div>
                            `;
                        });

                        if (html === "") {
                            html = `<div class="text-center text-slate-500 text-[8px] py-10 font-bold uppercase italic tracking-wider">No message logs. Start the conversation!</div>`;
                        }
                        
                        feed.innerHTML = html;
                        
                        if (wasAtBottom || feed.scrollTop === 0) {
                            feed.scrollTop = feed.scrollHeight;
                        }
                        pollAdminWidgetUnread();
                    }
                })
                .catch(err => console.error("Admin widget load messages failed:", err));
            }

            window.sendAdminWidgetMessage = function(e) {
                e.preventDefault();
                if (!activeAdviserId) return;

                const input = document.getElementById('admin-widget-chat-input');
                const message = input.value.trim();
                if (message === "") return;

                input.value = "";

                fetch('../backend/chat/send_message.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        receiver_id: activeAdviserId,
                        receiver_role: 'adviser',
                        message: message
                    })
                })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        loadAdminWidgetMessages();
                    }
                })
                .catch(err => console.error("Admin widget send message failed:", err));
            };

            window.pollAdminWidgetUnread = function() {
                fetch('../backend/chat/get_unread_chat_counts.php')
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        let totalUnread = 0;
                        const counts = data.counts || {};
                        
                        // Calculate total unread from the data directly (independent of DOM)
                        for (let id in counts) {
                            const count = parseInt(counts[id]) || 0;
                            // Skip summing the active adviser's count if the widget is open
                            if (parseInt(id) !== activeAdviserId || !widgetIsOpen) {
                                totalUnread += count;
                            }
                        }
                        
                        // Loop through all items and update their individual badges in the list
                        const items = document.querySelectorAll('.admin-widget-adviser-item');
                        items.forEach(item => {
                            const match = item.getAttribute('onclick').match(/selectAdminWidgetAdviser\((\d+)/);
                            if (match) {
                                const id = parseInt(match[1]);
                                const count = counts[id] || 0;
                                const badge = document.getElementById(`admin-widget-badge-${id}`);
                                
                                if (badge) {
                                    if (count > 0 && id !== activeAdviserId) {
                                        badge.innerText = count;
                                        badge.classList.remove('hidden');
                                        badge.classList.add('flex');
                                    } else {
                                        badge.classList.add('hidden');
                                        badge.classList.remove('flex');
                                    }
                                }
                            }
                        });

                        // Update global trigger badge
                        const globalBadge = document.getElementById('admin-widget-unread-badge');
                        if (globalBadge) {
                            if (totalUnread > 0) {
                                globalBadge.innerText = totalUnread;
                                globalBadge.classList.remove('hidden');
                            } else {
                                globalBadge.classList.add('hidden');
                            }
                        }
                    }
                })
                .catch(err => console.error("Admin widget unread counts poll failed:", err));
            };

            // Start polling unread counts
            pollAdminWidgetUnread();
            unreadPollInterval = setInterval(pollAdminWidgetUnread, 10000);
        })();
    </script>
<?php
}
?>
