<?php
if (session_status() === PHP_SESSION_NONE) { 
    $lifespan = 30 * 24 * 60 * 60;
    ini_set('session.cookie_lifetime', $lifespan);
    ini_set('session.gc_maxlifetime', $lifespan);
    session_set_cookie_params($lifespan, '/');
    session_start(); 
}

include(__DIR__ . '/backend/db_config.php');

if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    $role = $_SESSION['role'];
    header("Location: " . $role . "/" . $role . "_dashboard.php");
    exit();
}

$csrf_token = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CPMMIS | Management Console</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
        
        :root {
            --chmsu-green: #10b981;
            --chmsu-orange: #f59e0b;
            --chmsu-blue: #3b82f6;
            --bg-deep: #030712;
        }

        body { 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            background-color: var(--bg-deep);
            color: #f8fafc;
            overflow-y: auto;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        /* Ambient Background */
        .aurora { position: fixed; inset: 0; z-index: -1; filter: blur(100px); opacity: 0.35; }
        .blob { position: absolute; width: 400px; height: 400px; border-radius: 50%; animation: move 20s infinite alternate; }
        .blob-1 { background: var(--chmsu-green); top: -10%; left: -10%; }
        .blob-2 { background: var(--chmsu-blue); bottom: -10%; right: -10%; animation-delay: -5s; }

        @keyframes move {
            from { transform: translate(0, 0); }
            to { transform: translate(80px, 80px); }
        }

        /* Glass Panel */
        .premium-card {
            background: rgba(255, 255, 255, 0.03);
            backdrop-filter: blur(40px) saturate(180%);
            border: 1px solid rgba(255, 255, 255, 0.1);
            width: 100%;
            max-width: 900px;
            max-height: none;
            box-shadow: 0 0 80px rgba(0,0,0,0.5);
        }

        .side-panel { background: linear-gradient(160deg, rgba(16, 185, 129, 0.1) 0%, rgba(3, 7, 18, 0.8) 100%); }
        .input-wrapper { background: rgba(0, 0, 0, 0.3); border: 1px solid rgba(255, 255, 255, 0.05); transition: all 0.3s ease; }
        .input-wrapper:focus-within { border-color: var(--chmsu-green); background: rgba(0, 0, 0, 0.5); }
        .btn-elite { background: linear-gradient(135deg, #059669 0%, #10b981 100%); transition: all 0.3s ease; }
        .btn-elite:hover:not(:disabled) { transform: translateY(-1px); filter: brightness(1.1); }

        #toast {
            position: fixed; top: 2rem; left: 50%; transform: translateX(-50%) translateY(-20px);
            z-index: 1000; pointer-events: none; opacity: 0;
            transition: all 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }
        #toast.show { opacity: 1; transform: translateX(-50%) translateY(0); }
    </style>
</head>
<body>

    <div class="aurora"><div class="blob blob-1"></div><div class="blob blob-2"></div></div>

    <div id="toast">
        <div id="toast-bg" class="bg-slate-900/80 backdrop-blur-xl border border-rose-500/30 px-6 py-3 rounded-full flex items-center gap-4 shadow-2xl">
            <div id="toast-icon-bg" class="w-8 h-8 bg-rose-500 rounded-full flex items-center justify-center">
                <i id="toast-icon" class="fas fa-exclamation text-white text-xs"></i>
            </div>
            <p id="toast-msg" class="text-white font-bold uppercase tracking-widest text-[10px] whitespace-nowrap"></p>
        </div>
    </div>

    <main class="premium-card rounded-[3rem] overflow-hidden grid lg:grid-cols-12">
        <div class="lg:col-span-5 side-panel p-6 sm:p-10 flex flex-col justify-between border-r border-white/10 relative overflow-hidden">
            <div class="z-10">
                <div class="bg-white p-3 inline-block rounded-2xl shadow-lg mb-6">
                    <img src="chmsu.png" class="w-12 h-12 object-contain" alt="CHMSU Logo">
                </div>
                <h1 class="text-4xl font-black tracking-tighter text-white mb-2">CPMMIS</h1>
                <p class="text-amber-500 font-bold text-[10px] uppercase tracking-[0.4em] mb-8 flex items-center gap-3">
                    <span class="h-[1px] w-6 bg-amber-500"></span> SECURITY CONSOLE
                </p>
                <div class="space-y-4">
                    <div class="flex items-start gap-4">
                        <div class="w-1 text-gradient h-12 bg-gradient-to-b from-emerald-400 to-transparent rounded-full"></div>
                        <p class="text-slate-300 text-sm leading-snug font-light">
                            <span class="text-white font-semibold">Capstone Project Monitoring</span><br>
                            & Management Information System
                        </p>
                    </div>
                </div>
            </div>
            <div class="z-10">
                <div class="bg-white/5 backdrop-blur-md p-6 rounded-2xl border border-white/10">
                    <div class="flex items-center gap-3 mb-2">
                        <div class="w-2 h-2 rounded-full bg-emerald-500 shadow-[0_0_10px_#10b981]"></div>
                        <span class="text-[9px] font-black text-emerald-400 uppercase tracking-widest">Network Operational</span>
                    </div>
                    <p class="text-xs text-slate-400 font-medium italic">"Excellence in Research through Information Systems"</p>
                </div>
            </div>
        </div>

        <div class="lg:col-span-7 p-6 sm:p-10 lg:p-14 flex flex-col justify-center bg-black/20">
            <div class="mb-8">
                <h2 class="text-2xl font-bold text-white tracking-tight mb-2">System Access</h2>
                <p class="text-slate-400 font-medium text-sm">Provide credentials to initialize access.</p>
            </div>

            <form id="loginForm" method="POST" class="space-y-5" autocomplete="off">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">                        
                <div class="space-y-2">
                    <label class="text-[10px] font-black uppercase tracking-[0.2em] text-slate-500 ml-2">User ID</label>
                    <div class="input-wrapper flex items-center px-6 rounded-2xl group">
                        <i class="fas fa-fingerprint text-slate-500 mr-4 text-lg group-focus-within:text-emerald-500 transition-colors"></i>
                        <input type="text" name="username" required placeholder="Handle or ID" 
                               class="w-full py-4 bg-transparent outline-none text-white text-sm font-medium placeholder:text-slate-700">
                    </div>
                </div>
                <div class="space-y-2">
                    <label class="text-[10px] font-black uppercase tracking-[0.2em] text-slate-500 ml-2">Password</label>
                    <div class="input-wrapper flex items-center px-6 rounded-2xl group relative">
                        <i class="fas fa-shield-halved text-slate-500 mr-4 text-lg group-focus-within:text-emerald-500 transition-colors"></i>
                        <input type="password" id="login_pass" name="password" required placeholder="••••••••" 
                               class="w-full py-4 bg-transparent outline-none text-white text-sm font-medium placeholder:text-slate-700">
                        <button type="button" onclick="toggleVisibility('login_pass', 'eye_login')" class="absolute right-6 text-slate-600 hover:text-white transition-all">
                            <i id="eye_login" class="fas fa-eye-slash text-lg"></i>
                        </button>
                    </div>
                    <div class="flex justify-end pt-1">
                        <button type="button" onclick="toggleModal('forgot-modal')" class="text-[9px] font-bold text-slate-400 hover:text-emerald-400 transition-colors tracking-widest uppercase">Forgot Password?</button>
                    </div>
                </div>
                
                <button type="submit" id="loginBtn" class="btn-elite w-full text-white py-4 rounded-2xl font-black uppercase tracking-[0.25em] text-[10px] shadow-xl">Log in</button>
            </form>

            <div class="mt-8 flex items-center gap-4 text-center">
                <div class="h-[1px] flex-1 bg-white/5"></div>
                <button onclick="toggleModal('signup-modal')" class="text-amber-500 text-[10px] font-black uppercase tracking-[0.2em] hover:text-white transition-all">Signed up your group</button>
                <div class="h-[1px] flex-1 bg-white/5"></div>
            </div>
        </div>
    </main>

    <div id="signup-modal" class="fixed inset-0 z-[50] hidden items-center justify-center p-4 bg-black/90 backdrop-blur-2xl">
        <div class="bg-gradient-to-b from-slate-900 to-black w-full max-w-lg rounded-[2.5rem] border border-white/10 p-6 sm:p-10 relative overflow-hidden shadow-2xl">
            <button onclick="toggleModal('signup-modal')" class="absolute top-6 right-6 text-slate-500 hover:text-white text-xl transition-colors"><i class="fas fa-times"></i></button>
            <h3 class="text-xl font-bold text-white mb-6 uppercase tracking-tighter text-center">Account Registration</h3>
            
            <form id="registerForm" class="grid grid-cols-1 sm:grid-cols-2 gap-4" autocomplete="off">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">                       
                <div class="col-span-2 input-wrapper px-4 rounded-xl flex items-center">
                    <i class="fas fa-users text-slate-500 mr-3 text-sm"></i>
                    <input type="text" name="group_name" placeholder="Unique Group ID" required class="w-full py-3 bg-transparent outline-none text-white text-xs">
                </div>
                <div class="col-span-2 input-wrapper px-4 rounded-xl flex items-start pt-3">
                    <i class="fas fa-book text-slate-500 mr-3 text-sm mt-0.5"></i>
                    <textarea name="project_title" placeholder="Project Title" required class="w-full bg-transparent outline-none text-white text-xs h-16 resize-none custom-scrollbar uppercase"></textarea>
                </div>
                <div class="input-wrapper px-4 rounded-xl flex items-center">
                    <i class="fas fa-user text-slate-500 mr-3 text-sm"></i>
                    <input type="text" name="leader_name" placeholder="Leader Complete Name" required class="w-full py-3 bg-transparent outline-none text-white text-xs">
                </div>
                <div class="input-wrapper px-4 rounded-xl flex items-center">
                    <i class="fas fa-envelope text-slate-500 mr-3 text-sm"></i>
                    <input type="email" name="leader_email" placeholder="Email Address" required class="w-full py-3 bg-transparent outline-none text-white text-xs">
                </div>
                
                <div class="col-span-2 input-wrapper px-4 rounded-xl flex items-center relative">
                    <i class="fas fa-lock text-slate-500 mr-3 text-sm"></i>
                    <input type="password" id="reg_pass" name="password" placeholder="Group Access Password" required class="w-full py-3 bg-transparent outline-none text-white text-xs">
                    <button type="button" onclick="toggleVisibility('reg_pass', 'eye_reg')" class="absolute right-4 text-slate-600 hover:text-white transition-all">
                        <i id="eye_reg" class="fas fa-eye-slash text-sm"></i>
                    </button>
                </div>
                
                <button type="submit" id="regBtn" class="col-span-2 btn-elite text-white py-4 rounded-xl font-black uppercase text-[9px] tracking-widest mt-2 shadow-lg">Register Account</button>
            </form>
        </div>
    </div>

    <div id="forgot-modal" class="fixed inset-0 z-[50] hidden items-center justify-center p-4 bg-black/90 backdrop-blur-2xl">
        <div class="bg-gradient-to-b from-slate-900 to-black w-full max-w-md rounded-[2.5rem] border border-white/10 p-6 sm:p-10 relative overflow-hidden shadow-2xl overflow-y-auto max-h-[90vh]">
            <button onclick="toggleModal('forgot-modal')" class="absolute top-6 right-6 text-slate-500 hover:text-white text-xl transition-colors"><i class="fas fa-times"></i></button>
            <h3 class="text-xl font-bold text-white mb-2 uppercase tracking-tighter text-center">Password Recovery</h3>
            <p id="forgot-desc" class="text-xs text-slate-400 text-center mb-6 font-medium">Enter your registered email address to receive an OTP.</p>
            
            <form id="forgotForm" class="space-y-4" autocomplete="off" onsubmit="event.preventDefault(); resetPasswordFinal();">
                <!-- STEP 1: Email -->
                <div id="step-1">
                    <div class="input-wrapper px-4 rounded-xl flex items-center">
                        <i class="fas fa-envelope text-slate-500 mr-3 text-sm"></i>
                        <input type="email" id="forgot_email" name="email" placeholder="Registered Email Address" required class="w-full py-3 bg-transparent outline-none text-white text-xs">
                    </div>
                    <button type="button" id="sendOtpBtn" onclick="sendOtp()" class="w-full btn-elite text-white py-4 rounded-xl font-black uppercase text-[9px] tracking-widest mt-4 shadow-lg">Send Recovery Code</button>
                </div>

                <!-- STEP 2: OTP -->
                <div id="step-2" class="hidden">
                    <div class="input-wrapper px-4 rounded-xl flex items-center">
                        <i class="fas fa-key text-slate-500 mr-3 text-sm"></i>
                        <input type="text" id="forgot_otp" name="otp" placeholder="6-Digit OTP Code" class="w-full py-3 bg-transparent outline-none text-white text-xs text-center tracking-[0.5em] font-bold uppercase">
                    </div>
                    <button type="button" id="verifyOtpBtn" onclick="verifyOtp()" class="w-full btn-elite text-white py-4 rounded-xl font-black uppercase text-[9px] tracking-widest mt-4 shadow-lg">Verify Code</button>
                </div>

                <!-- STEP 3: New Password -->
                <div id="step-3" class="hidden space-y-4">
                    <div class="input-wrapper px-4 rounded-xl flex items-center relative">
                        <i class="fas fa-lock text-slate-500 mr-3 text-sm"></i>
                        <input type="password" id="forgot_new_pass" name="new_password" placeholder="New Password" class="w-full py-3 bg-transparent outline-none text-white text-xs">
                        <button type="button" onclick="toggleVisibility('forgot_new_pass', 'eye_forgot1')" class="absolute right-4 text-slate-600 hover:text-white transition-all"><i id="eye_forgot1" class="fas fa-eye-slash text-sm"></i></button>
                    </div>
                    <div class="input-wrapper px-4 rounded-xl flex items-center relative">
                        <i class="fas fa-check-circle text-slate-500 mr-3 text-sm"></i>
                        <input type="password" id="forgot_conf_pass" name="conf_password" placeholder="Confirm New Password" class="w-full py-3 bg-transparent outline-none text-white text-xs">
                        <button type="button" onclick="toggleVisibility('forgot_conf_pass', 'eye_forgot2')" class="absolute right-4 text-slate-600 hover:text-white transition-all"><i id="eye_forgot2" class="fas fa-eye-slash text-sm"></i></button>
                    </div>
                    <button type="submit" id="resetPassBtn" class="w-full btn-elite text-white py-4 rounded-xl font-black uppercase text-[9px] tracking-widest mt-4 shadow-lg">Save New Password</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function showToast(msg, type = 'success') {
            const t = document.getElementById('toast');
            const bg = document.getElementById('toast-bg');
            const iconBg = document.getElementById('toast-icon-bg');
            const icon = document.getElementById('toast-icon');
            
            document.getElementById('toast-msg').innerText = msg;
            
            if (type === 'error' || type === 'pending') {
                bg.className = "bg-slate-900/80 backdrop-blur-xl border border-rose-500/30 px-6 py-3 rounded-full flex items-center gap-4 shadow-2xl";
                iconBg.className = "w-8 h-8 bg-rose-500 rounded-full flex items-center justify-center";
                icon.className = "fas fa-exclamation text-white text-xs";
            } else {
                bg.className = "bg-slate-900/80 backdrop-blur-xl border border-emerald-500/30 px-6 py-3 rounded-full flex items-center gap-4 shadow-2xl";
                iconBg.className = "w-8 h-8 bg-emerald-500 rounded-full flex items-center justify-center";
                icon.className = "fas fa-check text-white text-xs";
            }
            
            t.classList.add('show');
            setTimeout(() => t.classList.remove('show'), 4000);
        }
        
        function toggleModal(id) { const m = document.getElementById(id); if(m) { m.classList.toggle('hidden'); m.classList.toggle('flex'); } }
        function toggleVisibility(i, e) { const x = document.getElementById(i); const y = document.getElementById(e); x.type = x.type === "password" ? "text" : "password"; y.classList.toggle('fa-eye-slash'); y.classList.toggle('fa-eye'); }

        document.getElementById('loginForm').addEventListener('submit', function(e) {
            e.preventDefault(); 
            const btn = document.getElementById('loginBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-circle-notch fa-spin mr-2"></i> Verifying...';

            fetch('backend/auth/login_process.php', { method: 'POST', body: new FormData(this) })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast("Access Granted. Redirecting...", "success");
                    setTimeout(() => { window.location.href = data.role + "/" + data.role + "_dashboard.php"; }, 1000);
                } else if (data.status === 'pending') {
                    btn.disabled = false; btn.innerHTML = "Log in";
                    showToast(data.message, 'pending');
                } else {
                    btn.disabled = false; btn.innerHTML = "Log in";
                    // Dynamic bypass skips mapping inside lower page DOM nodes, triggering ONLY upper tracking notification toast alerts cleanly
                    showToast(data.message || "The user or password you entered is incorrect.", 'error');
                }
            })
            .catch(() => {
                btn.disabled = false; btn.innerHTML = "Log in";
                showToast("Backend Connection Failed.", 'error');
            });
        });

        document.getElementById('registerForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const btn = document.getElementById('regBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-circle-notch fa-spin mr-2"></i> Submitting...';

            fetch('backend/groups/register_group.php', { method: 'POST', body: new FormData(this) })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.innerHTML = "Register Account";
                if (data.status === 'success') {
                    showToast(data.message, 'success');
                    this.reset();
                    setTimeout(() => { toggleModal('signup-modal'); }, 1500);
                } else {
                    showToast(data.message, 'error');
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.innerHTML = "Register Account";
                showToast("Connection to registration endpoint failed.", 'error');
            });
        });

        function sendOtp() {
            const email = document.getElementById('forgot_email').value;
            if(!email) { showToast('Please enter your email address.', 'error'); return; }
            
            const btn = document.getElementById('sendOtpBtn');
            btn.disabled = true; btn.innerHTML = '<i class="fas fa-circle-notch fa-spin mr-2"></i> Sending...';

            let formData = new FormData();
            formData.append('email', email);

            fetch('backend/auth/send_otp.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false; btn.innerHTML = 'Send Recovery Code';
                if(data.status === 'success') {
                    showToast(data.message, 'success');
                    document.getElementById('step-1').classList.add('hidden');
                    document.getElementById('step-2').classList.remove('hidden');
                    document.getElementById('forgot-desc').innerText = 'Enter the 6-digit code sent to your email.';
                } else {
                    showToast(data.message, 'error');
                }
            }).catch(() => { btn.disabled = false; btn.innerHTML = 'Send Recovery Code'; showToast('Connection failed.', 'error'); });
        }

        function verifyOtp() {
            const email = document.getElementById('forgot_email').value;
            const otp = document.getElementById('forgot_otp').value;
            if(!otp) { showToast('Please enter the OTP.', 'error'); return; }

            const btn = document.getElementById('verifyOtpBtn');
            btn.disabled = true; btn.innerHTML = '<i class="fas fa-circle-notch fa-spin mr-2"></i> Verifying...';

            let formData = new FormData();
            formData.append('email', email); formData.append('otp', otp);

            fetch('backend/auth/verify_otp.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false; btn.innerHTML = 'Verify Code';
                if(data.status === 'success') {
                    showToast(data.message, 'success');
                    document.getElementById('step-2').classList.add('hidden');
                    document.getElementById('step-3').classList.remove('hidden');
                    document.getElementById('forgot-desc').innerText = 'Create and confirm your new password.';
                } else {
                    showToast(data.message, 'error');
                }
            }).catch(() => { btn.disabled = false; btn.innerHTML = 'Verify Code'; showToast('Connection failed.', 'error'); });
        }

        function resetPasswordFinal() {
            const email = document.getElementById('forgot_email').value;
            const otp = document.getElementById('forgot_otp').value;
            const new_pass = document.getElementById('forgot_new_pass').value;
            const conf_pass = document.getElementById('forgot_conf_pass').value;

            if(!new_pass || !conf_pass) { showToast('Please fill all password fields.', 'error'); return; }
            if(new_pass !== conf_pass) { showToast('Passwords do not match.', 'error'); return; }

            const btn = document.getElementById('resetPassBtn');
            btn.disabled = true; btn.innerHTML = '<i class="fas fa-circle-notch fa-spin mr-2"></i> Saving...';

            let formData = new FormData();
            formData.append('email', email); formData.append('otp', otp); formData.append('new_password', new_pass);

            fetch('backend/auth/reset_password_final.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false; btn.innerHTML = 'Save New Password';
                if(data.status === 'success') {
                    showToast(data.message, 'success');
                    document.getElementById('forgotForm').reset();
                    setTimeout(() => { 
                        toggleModal('forgot-modal'); 
                        document.getElementById('step-3').classList.add('hidden');
                        document.getElementById('step-1').classList.remove('hidden');
                        document.getElementById('forgot-desc').innerText = 'Enter your registered email address to receive an OTP.';
                    }, 2000);
                } else {
                    showToast(data.message, 'error');
                }
            }).catch(() => { btn.disabled = false; btn.innerHTML = 'Save New Password'; showToast('Connection failed.', 'error'); });
        }
    </script>
</body>
</html>
