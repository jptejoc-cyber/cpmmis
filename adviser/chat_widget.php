<?php
// Ensure db connection is active
if (!isset($conn)) {
    include_once(__DIR__ . '/../backend/db_config.php');
}

// Session Check
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}

// Only render if logged in as adviser
if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'adviser') {
    $adviser_id = $_SESSION['user_id'];
    
    // Fetch the primary administrator account to chat with
    $w_admin_q = mysqli_query($conn, "SELECT id, username, full_name FROM admin ORDER BY id ASC LIMIT 1");
    $w_admin = mysqli_fetch_assoc($w_admin_q);
    $w_admin_id = $w_admin['id'] ?? 1;
    $w_admin_name = $w_admin['full_name'] ?: 'System Admin';
?>
    <!-- FLOATING CHAT TRIGGER BUBBLE -->
    <div id="chat-widget-bubble" onclick="toggleChatWidget()" class="fixed bottom-4 right-4 w-12 h-12 rounded-full bg-gradient-to-tr from-emerald-600 to-teal-500 shadow-2xl flex items-center justify-center cursor-pointer hover:scale-110 active:scale-95 transition-all z-[9999] border border-white/20">
        <div class="relative w-full h-full flex items-center justify-center">
            <!-- Chat icon inside the bubble -->
            <i class="fas fa-comment-dots text-white text-lg"></i>
            <!-- Active/Online status indicator dot -->
            <span id="widget-bubble-status-dot" class="absolute bottom-0 right-0 w-3.5 h-3.5 bg-slate-500 border-2 border-slate-950 rounded-full"></span>
            <!-- Unread badge -->
            <span id="widget-unread-badge" class="hidden absolute -top-1.5 -right-1.5 min-w-[20px] h-[20px] bg-rose-600 text-white text-[10px] font-black rounded-full flex items-center justify-center shadow-lg border border-white/20">0</span>
        </div>
    </div>

    <!-- FLOATING CHAT WINDOW -->
    <div id="chat-widget-window" class="fixed bottom-0 right-20 w-[320px] h-[400px] premium-card rounded-t-2xl rounded-b-none shadow-2xl border border-white/10 border-b-0 bg-slate-950/95 backdrop-blur-3xl hidden flex-col overflow-hidden z-[9999] animate-scale-in">
        <!-- Header -->
        <div class="p-3 border-b border-white/5 bg-white/5 flex justify-between items-center shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-xl bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 flex items-center justify-center font-black text-xs shadow-md">
                    AD
                </div>
                <div>
                    <h3 class="text-xs font-black text-white uppercase tracking-wide"><?php echo htmlspecialchars($w_admin_name); ?></h3>
                    <p id="widget-header-status" class="text-[8px] text-slate-500 font-bold uppercase tracking-widest mt-0.5 flex items-center gap-1">
                        <span id="widget-header-status-dot" class="w-1.5 h-1.5 bg-slate-500 rounded-full"></span> <span id="widget-header-status-text">Offline</span>
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <button onclick="toggleChatWidget()" class="w-7 h-7 rounded-lg bg-white/5 text-slate-400 hover:text-white transition flex items-center justify-center"><i class="fas fa-minus text-[10px]"></i></button>
            </div>
        </div>

        <!-- Feed -->
        <div id="widget-message-feed" class="flex-1 overflow-y-auto p-4 space-y-3 custom-scrollbar bg-black/10">
            <!-- Dynamic messages list -->
        </div>

        <!-- Input Form -->
        <form onsubmit="sendWidgetMessage(event)" class="p-3 border-t border-white/5 bg-white/5 flex gap-2 items-center shrink-0">
            <input type="text" id="widget-chat-input" placeholder="Type a message to admin..." required autocomplete="off" class="flex-1 px-4 py-2.5 bg-black/40 border border-white/5 text-white rounded-xl outline-none focus:border-emerald-500 transition text-[11px] font-bold">
            <button type="submit" class="w-9 h-9 bg-gradient-to-r from-emerald-600 to-teal-500 text-white rounded-xl flex items-center justify-center shadow-lg hover:brightness-110 active:scale-95 transition-all shrink-0">
                <i class="fas fa-paper-plane text-xs"></i>
            </button>
        </form>
    </div>

    <!-- WIDGET JS LOGIC -->
    <script>
        (function() {
            const widgetAdminId = <?php echo $w_admin_id; ?>;
            let widgetIsOpen = false;
            let widgetPollInterval = null;
            let adminIsOnline = false;

            // --- HEARTBEAT: Signal this adviser is active ---
            function sendHeartbeat() {
                fetch('../backend/chat/heartbeat.php').catch(() => {});
            }
            sendHeartbeat();
            setInterval(sendHeartbeat, 30000);

            // --- ONLINE STATUS: Check if admin is active ---
            function checkAdminOnlineStatus() {
                fetch(`../backend/chat/check_online_status.php?user_id=${widgetAdminId}&role=admin`)
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        adminIsOnline = data.is_online;
                        updateOnlineUI(adminIsOnline);
                    }
                })
                .catch(() => {});
            }

            function updateOnlineUI(isOnline) {
                const bubbleDot = document.getElementById('widget-bubble-status-dot');
                const headerDot = document.getElementById('widget-header-status-dot');
                const headerText = document.getElementById('widget-header-status-text');
                const headerP = document.getElementById('widget-header-status');

                if (isOnline) {
                    if (bubbleDot) { bubbleDot.className = 'absolute bottom-0 right-0 w-3.5 h-3.5 bg-emerald-500 border-2 border-slate-950 rounded-full'; }
                    if (headerDot) { headerDot.className = 'w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse'; }
                    if (headerText) { headerText.innerText = 'Active now'; }
                    if (headerP) { headerP.className = 'text-[8px] text-emerald-400 font-bold uppercase tracking-widest mt-0.5 flex items-center gap-1'; }
                } else {
                    if (bubbleDot) { bubbleDot.className = 'absolute bottom-0 right-0 w-3.5 h-3.5 bg-slate-500 border-2 border-slate-950 rounded-full'; }
                    if (headerDot) { headerDot.className = 'w-1.5 h-1.5 bg-slate-500 rounded-full'; }
                    if (headerText) { headerText.innerText = 'Offline'; }
                    if (headerP) { headerP.className = 'text-[8px] text-slate-500 font-bold uppercase tracking-widest mt-0.5 flex items-center gap-1'; }
                }
            }

            checkAdminOnlineStatus();
            setInterval(checkAdminOnlineStatus, 15000);

            window.toggleChatWidget = function() {
                const windowEl = document.getElementById('chat-widget-window');
                widgetIsOpen = !widgetIsOpen;
                
                if (widgetIsOpen) {
                    windowEl.classList.remove('hidden');
                    windowEl.classList.add('flex');
                    loadWidgetMessages();
                    
                    // Start polling
                    if (widgetPollInterval) clearInterval(widgetPollInterval);
                    widgetPollInterval = setInterval(loadWidgetMessages, 3000);
                    
                    // Mark read
                    const badge = document.getElementById('widget-unread-badge');
                    badge.classList.add('hidden');
                    
                    // Auto Focus
                    document.getElementById('widget-chat-input').focus();
                } else {
                    windowEl.classList.add('hidden');
                    windowEl.classList.remove('flex');
                    if (widgetPollInterval) {
                        clearInterval(widgetPollInterval);
                        widgetPollInterval = null;
                    }
                    pollWidgetUnread();
                }
            };

            function loadWidgetMessages() {
                if (!widgetAdminId) return;
                
                fetch(`../backend/chat/get_messages.php?other_id=${widgetAdminId}&other_role=admin`)
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        const feed = document.getElementById('widget-message-feed');
                        const wasAtBottom = feed.scrollHeight - feed.clientHeight <= feed.scrollTop + 100;
                        
                        let html = "";
                        data.messages.forEach(msg => {
                            const isMe = (msg.sender_role === 'adviser');
                            const bubbleClass = isMe 
                                ? "bg-emerald-600 text-white rounded-tr-none ml-auto" 
                                : "bg-white/5 text-slate-200 rounded-tl-none mr-auto border border-white/5";
                            
                            const time = new Date(msg.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                            
                            html += `
                                <div class="flex ${isMe ? 'justify-end' : 'justify-start'} w-full">
                                    <div class="max-w-[75%] p-3 rounded-xl shadow-md ${bubbleClass} text-[11px] font-bold leading-relaxed break-words">
                                        <p>${msg.message}</p>
                                        <span class="block text-[7px] text-slate-400 mt-1.5 text-right uppercase font-black tracking-wider">${time}</span>
                                    </div>
                                </div>
                            `;
                        });

                        if (html === "") {
                            html = `<div class="text-center text-slate-500 text-[8px] py-10 font-bold uppercase italic tracking-wider">No messages. Ask admin support anything!</div>`;
                        }
                        
                        feed.innerHTML = html;
                        
                        if (wasAtBottom || feed.scrollTop === 0) {
                            feed.scrollTop = feed.scrollHeight;
                        }
                    }
                })
                .catch(err => console.error("Widget message load failure:", err));
            }

            window.sendWidgetMessage = function(e) {
                e.preventDefault();
                const input = document.getElementById('widget-chat-input');
                const message = input.value.trim();
                if (message === "") return;

                input.value = "";

                fetch('../backend/chat/send_message.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        receiver_id: widgetAdminId,
                        receiver_role: 'admin',
                        message: message
                    })
                })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        loadWidgetMessages();
                    }
                })
                .catch(err => console.error("Widget send failure:", err));
            };

            // Dynamic unread count checker using dedicated endpoint
            window.pollWidgetUnread = function() {
                if (widgetIsOpen) return;
                fetch('../backend/chat/get_adviser_unread_count.php')
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        const unreadCount = data.count;
                        const badge = document.getElementById('widget-unread-badge');
                        if (unreadCount > 0) {
                            badge.innerText = unreadCount;
                            badge.classList.remove('hidden');
                        } else {
                            badge.classList.add('hidden');
                        }
                    }
                })
                .catch(err => console.error("Widget unread check error:", err));
            };

            // Initial and interval check
            pollWidgetUnread();
            setInterval(pollWidgetUnread, 5000);
        })();
    </script>
<?php
}
?>
