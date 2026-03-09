<?php
/**
 * หน้า Reset Password สำหรับ Admin
 */

declare(strict_types = 1)
;

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
startSession();
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true);

if (!isAdmin()) {
    header('Location: index.php');
    exit;
}

$pdo = getDB();
$rawBrandingConfig = getSystemConfig($pdo);
$branding = getBrandingConfig($rawBrandingConfig);
$systemName = (string)($branding['system_name'] ?? 'ระบบเลือกกิจกรรมชุมนุม');
$schoolName = (string)($branding['school_name'] ?? 'โรงเรียนศรียาภัย');
$siteLogo = (string)($branding['site_logo'] ?? 'SP_LOGO-1536x1536-1.png');
$siteFavicon = (string)($branding['site_favicon'] ?? 'SP_LOGO-1536x1536-1.png');
$themeColors = getThemeColorConfig($rawBrandingConfig);
$themeCssVariables = buildThemeCssVariableString($themeColors);
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet, max-image-preview:none">
    <meta name="googlebot" content="noindex, nofollow, noarchive, nosnippet, max-image-preview:none">
    <meta name="theme-color" content="<?php echo e($themeColors['theme_primary_color'] ?? '#ff8a00'); ?>">
    <title>เปลี่ยนรหัสผ่าน - <?php echo e($systemName); ?></title>
    <link rel="icon" href="<?php echo e($siteFavicon); ?>" type="image/png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        :root {
            <?php echo e($themeCssVariables); ?>
        }
    </style>
</head>

<body class="bg-gray-100 min-h-screen flex flex-col" style="font-family: 'Sarabun', sans-serif;">
    <!-- Header -->
    <header class="bg-white shadow-sm sticky top-0 z-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <a href="admin.php" class="text-gray-400 hover:text-gray-600 transition mr-1" title="กลับหน้า Admin">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                </a>
                <div
                    class="w-8 h-8 bg-orange-600 rounded-lg flex items-center justify-center shadow-lg shadow-orange-200">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z">
                        </path>
                    </svg>
                </div>
                <h1 class="text-xl font-bold text-gray-800">เปลี่ยนรหัสผ่าน Admin</h1>
            </div>
            <a href="admin.php"
                class="text-sm bg-gray-100 text-gray-700 px-4 py-2 rounded-lg hover:bg-gray-200 transition font-medium">กลับหน้า
                Admin</a>
        </div>
    </header>

    <main class="flex-1 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-8">
            <!-- Icon -->
            <div class="text-center mb-6">
                <div class="w-20 h-20 mx-auto mb-4">
                    <img src="<?php echo e($siteLogo); ?>" alt="Logo" class="w-full h-full object-contain">
                </div>
                <h2 class="text-2xl font-bold text-gray-800">ตั้งรหัสผ่านใหม่</h2>
                <p class="text-gray-500 text-sm mt-1"><?php echo e($schoolName); ?></p>
            </div>

            <form id="reset-form" class="space-y-5">

                <!-- รหัสผ่านใหม่ -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">รหัสผ่านใหม่</label>
                    <div class="relative">
                        <input type="password" id="new-password"
                            class="w-full px-4 py-3 rounded-lg border border-gray-300 focus:ring-2 focus:ring-orange-500 focus:border-orange-500 outline-none transition pr-12"
                            placeholder="อย่างน้อย 4 ตัวอักษร" required minlength="4">
                        <button type="button" onclick="togglePassword('new-password', this)"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z">
                                </path>
                            </svg>
                        </button>
                    </div>
                    <div id="password-strength" class="mt-1.5 hidden">
                        <div class="flex gap-1">
                            <div id="strength-1" class="h-1 flex-1 rounded-full bg-gray-200"></div>
                            <div id="strength-2" class="h-1 flex-1 rounded-full bg-gray-200"></div>
                            <div id="strength-3" class="h-1 flex-1 rounded-full bg-gray-200"></div>
                            <div id="strength-4" class="h-1 flex-1 rounded-full bg-gray-200"></div>
                        </div>
                        <p id="strength-text" class="text-xs text-gray-400 mt-1"></p>
                    </div>
                </div>

                <!-- ยืนยันรหัสผ่านใหม่ -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ยืนยันรหัสผ่านใหม่</label>
                    <div class="relative">
                        <input type="password" id="confirm-password"
                            class="w-full px-4 py-3 rounded-lg border border-gray-300 focus:ring-2 focus:ring-orange-500 focus:border-orange-500 outline-none transition pr-12"
                            placeholder="กรอกรหัสผ่านใหม่อีกครั้ง" required>
                        <button type="button" onclick="togglePassword('confirm-password', this)"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z">
                                </path>
                            </svg>
                        </button>
                    </div>
                    <p id="match-error" class="text-xs text-red-500 mt-1 hidden">รหัสผ่านไม่ตรงกัน</p>
                </div>

                <!-- Submit -->
                <button type="submit" id="submit-btn"
                    class="w-full bg-orange-600 text-white py-3 rounded-lg font-semibold hover:bg-orange-700 transition shadow-md hover:shadow-lg disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z">
                        </path>
                    </svg>
                    บันทึกรหัสผ่านใหม่
                </button>
            </form>
        </div>
    </main>

    <footer class="site-footer-shell bg-white/90 border-t py-3">
        <p class="site-footer-line">&copy; 2025 นายกษิดิ์พัฒน์ สุมนัสพงศ์ ครูโรงเรียนศรียาภัย. All rights reserved.</p>
    </footer>

    <script>
        'use strict';

        let csrfToken = '';

        // ดึง CSRF token
        async function init() {
            const res = await fetch('api/session.php');
            const data = await res.json();
            if (data.success) csrfToken = data.csrf_token || '';
        }

        // Toggle password visibility
        function togglePassword(inputId, btn) {
            const input = document.getElementById(inputId);
            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            btn.innerHTML = isPassword
                ? '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.878 9.878L3 3m6.878 6.878L21 21"></path></svg>'
                : '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>';
        }

        // Password strength indicator
        document.getElementById('new-password').addEventListener('input', function () {
            const pwd = this.value;
            const strengthDiv = document.getElementById('password-strength');
            const bars = [document.getElementById('strength-1'), document.getElementById('strength-2'), document.getElementById('strength-3'), document.getElementById('strength-4')];
            const text = document.getElementById('strength-text');

            if (pwd.length === 0) { strengthDiv.classList.add('hidden'); return; }
            strengthDiv.classList.remove('hidden');

            let score = 0;
            if (pwd.length >= 4) score++;
            if (pwd.length >= 8) score++;
            if (/[A-Z]/.test(pwd) && /[a-z]/.test(pwd)) score++;
            if (/[0-9]/.test(pwd) && /[^a-zA-Z0-9]/.test(pwd)) score++;

            const colors = ['bg-red-500', 'bg-orange-500', 'bg-yellow-500', 'bg-green-500'];
            const labels = ['อ่อนมาก', 'อ่อน', 'ปานกลาง', 'แข็งแรง'];
            const textColors = ['text-red-500', 'text-orange-500', 'text-yellow-600', 'text-green-600'];

            bars.forEach((bar, i) => {
                bar.className = `h-1 flex-1 rounded-full ${i < score ? colors[Math.max(0, score - 1)] : 'bg-gray-200'}`;
            });
            text.textContent = labels[Math.max(0, score - 1)] || '';
            text.className = `text-xs mt-1 ${textColors[Math.max(0, score - 1)] || 'text-gray-400'}`;

            checkMatch();
        });

        // Check password match
        document.getElementById('confirm-password').addEventListener('input', checkMatch);

        function checkMatch() {
            const newPwd = document.getElementById('new-password').value;
            const confirmPwd = document.getElementById('confirm-password').value;
            const error = document.getElementById('match-error');
            const confirmInput = document.getElementById('confirm-password');

            if (confirmPwd.length === 0) {
                error.classList.add('hidden');
                confirmInput.classList.remove('border-red-500', 'border-green-500');
                return;
            }

            if (newPwd !== confirmPwd) {
                error.classList.remove('hidden');
                confirmInput.classList.add('border-red-500');
                confirmInput.classList.remove('border-green-500');
            } else {
                error.classList.add('hidden');
                confirmInput.classList.remove('border-red-500');
                confirmInput.classList.add('border-green-500');
            }
        }

        // Submit
        document.getElementById('reset-form').addEventListener('submit', async (e) => {
            e.preventDefault();


            const newPassword = document.getElementById('new-password').value;
            const confirmPassword = document.getElementById('confirm-password').value;

            if (newPassword !== confirmPassword) {
                Swal.fire({ icon: 'error', title: 'รหัสผ่านไม่ตรงกัน', text: 'กรุณากรอกรหัสผ่านใหม่ให้ตรงกันทั้ง 2 ช่อง', confirmButtonColor: '#ea580c' });
                return;
            }

            if (newPassword.length < 4) {
                Swal.fire({ icon: 'error', title: 'รหัสผ่านสั้นเกินไป', text: 'รหัสผ่านใหม่ต้องมีอย่างน้อย 4 ตัวอักษร', confirmButtonColor: '#ea580c' });
                return;
            }

            const btn = document.getElementById('submit-btn');
            btn.disabled = true;
            btn.innerHTML = '<div class="spinner" style="width:20px;height:20px;border-width:2px;"></div> กำลังบันทึก...';

            try {
                const res = await fetch('api/admin/reset_password.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify({ new_password: newPassword, confirm_password: confirmPassword }),
                });
                const data = await res.json();

                if (data.success) {
                    await Swal.fire({ icon: 'success', title: 'สำเร็จ!', text: data.message, confirmButtonColor: '#ea580c' });
                    window.location.href = 'admin.php';
                } else {
                    Swal.fire({ icon: 'error', title: 'ไม่สำเร็จ', text: data.message, confirmButtonColor: '#ea580c' });
                }
            } catch (err) {
                Swal.fire({ icon: 'error', title: 'Error', text: 'เกิดข้อผิดพลาดในการเชื่อมต่อ', confirmButtonColor: '#ea580c' });
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg> บันทึกรหัสผ่านใหม่';
            }
        });

        document.addEventListener('DOMContentLoaded', init);
    </script>
</body>

</html>
