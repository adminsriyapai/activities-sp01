const V = window.__JSVER || Date.now();
const { State } = await import(`./state.js?v=${V}`);
const { esc, normalizeLevel } = await import(`./utils.js?v=${V}`);
const { apiFetch } = await import(`./api.js?v=${V}`);
const { renderPublicCharts } = await import(`./charts.js?v=${V}`);

const BRANDING = window.PUBLIC_BRANDING || {};
const BRAND_SCHOOL_NAME = String(BRANDING.schoolName || 'School');
const BRAND_TERM_LABEL = String(BRANDING.activeTermLabel || '').trim();
const BRAND_HEADER_SUBTITLE = BRAND_TERM_LABEL ? `${BRAND_SCHOOL_NAME} | ${BRAND_TERM_LABEL}` : BRAND_SCHOOL_NAME;
const LOGOUT_LABEL = '\u0e2d\u0e2d\u0e01\u0e08\u0e32\u0e01\u0e23\u0e30\u0e1a\u0e1a';
const LOGIN_LABEL = '\u0e40\u0e02\u0e49\u0e32\u0e2a\u0e39\u0e48\u0e23\u0e30\u0e1a\u0e1a';
const WELCOME_LABEL = '\u0e22\u0e34\u0e19\u0e14\u0e35\u0e15\u0e49\u0e2d\u0e19\u0e23\u0e31\u0e1a,';
const modalScrollLock = {
    locked: false,
    scrollY: 0,
    bodyStyle: {
        overflow: '',
        position: '',
        top: '',
        left: '',
        right: '',
        width: ''
    },
    htmlStyle: {
        overflow: ''
    }
};
function lockBackgroundScroll() {
    if (modalScrollLock.locked) return;
    modalScrollLock.locked = true;
    modalScrollLock.scrollY = window.scrollY || window.pageYOffset || 0;

    modalScrollLock.bodyStyle.overflow = document.body.style.overflow;
    modalScrollLock.bodyStyle.position = document.body.style.position;
    modalScrollLock.bodyStyle.top = document.body.style.top;
    modalScrollLock.bodyStyle.left = document.body.style.left;
    modalScrollLock.bodyStyle.right = document.body.style.right;
    modalScrollLock.bodyStyle.width = document.body.style.width;
    modalScrollLock.htmlStyle.overflow = document.documentElement.style.overflow;

    document.documentElement.style.overflow = 'hidden';
    document.body.style.overflow = 'hidden';
    document.body.style.position = 'fixed';
    document.body.style.top = `-${modalScrollLock.scrollY}px`;
    document.body.style.left = '0';
    document.body.style.right = '0';
    document.body.style.width = '100%';
}

function unlockBackgroundScroll() {
    if (!modalScrollLock.locked) return;
    const restoreY = modalScrollLock.scrollY;

    document.documentElement.style.overflow = modalScrollLock.htmlStyle.overflow;
    document.body.style.overflow = modalScrollLock.bodyStyle.overflow;
    document.body.style.position = modalScrollLock.bodyStyle.position;
    document.body.style.top = modalScrollLock.bodyStyle.top;
    document.body.style.left = modalScrollLock.bodyStyle.left;
    document.body.style.right = modalScrollLock.bodyStyle.right;
    document.body.style.width = modalScrollLock.bodyStyle.width;

    modalScrollLock.locked = false;
    modalScrollLock.scrollY = 0;
    window.scrollTo(0, restoreY);
}

function splitTeacherNames(rawTeacherNames) {
    return String(rawTeacherNames || '')
        .split(/[|,]/)
        .map((name) => name.trim())
        .filter(Boolean);
}

function renderTeacherNamesMultiline(rawTeacherNames, lineClass = '') {
    const safeClass = String(lineClass || '').trim();
    const names = splitTeacherNames(rawTeacherNames);
    if (names.length === 0) {
        return `<div${safeClass ? ` class="${safeClass}"` : ''}>-</div>`;
    }
    return names
        .map((name) => `<div${safeClass ? ` class="${safeClass}"` : ''}>${esc(name)}</div>`)
        .join('');
}


// ... (existing imports and renderHeader) ...

export function renderHeader() {
    const userInfoEl = document.getElementById('hero-user-info');
    const authBtnEl = document.getElementById('header-auth-btn');
    if (!authBtnEl) return;

    if (State.user) {
        if (userInfoEl) {
            userInfoEl.innerHTML = `<span class="opacity-80">${WELCOME_LABEL}</span> <span class="font-bold">${State.user.prefix}${State.user.name}</span> <span class="bg-white/20 px-2 py-0.5 rounded text-sm">${State.user.level}</span>`;
        }
        authBtnEl.classList.add('hidden');
        authBtnEl.innerHTML = '';
    } else {
        if (userInfoEl) {
            userInfoEl.textContent = BRAND_HEADER_SUBTITLE;
        }
        authBtnEl.classList.remove('hidden');
        authBtnEl.innerHTML = `<button onclick="showView('login')" class="compact-mobile-btn text-sm bg-gradient-to-r from-red-500 to-orange-500 text-white px-6 py-2 rounded-full font-bold hover:from-red-600 hover:to-orange-600 transition shadow-lg hover:shadow-orange-500/30 flex items-center gap-2 whitespace-nowrap"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"></path></svg> ${LOGIN_LABEL}</button>`;
    }
}

export function renderBanners() {
    const guestBanner = document.getElementById('guest-banner');
    const systemBanner = document.getElementById('system-closed-banner');

    // System Closed Banner
    if (systemBanner) {
        if (!State.isOpen) {
            systemBanner.classList.remove('hidden');
        } else {
            systemBanner.classList.add('hidden');
        }
    }

    // Guest Banner
    if (guestBanner) {
        if (!State.user) {
            guestBanner.classList.remove('hidden');
        } else {
            guestBanner.classList.add('hidden');
        }
    }
}

export function renderStudentInfo() {
    const card = document.getElementById('student-info-card');

    card.className = 'student-profile-card relative overflow-hidden bg-white rounded-2xl shadow-lg border border-orange-100 p-6 group hover:shadow-xl transition h-full flex flex-col justify-between md:col-span-2 lg:col-span-1';
    card.classList.remove('hidden');

    // Guest Mode
    if (!State.user) {
        card.innerHTML = `
             <div class="absolute top-0 right-0 -mt-4 -mr-4 w-24 h-24 rounded-full bg-gray-50 transition group-hover:scale-110"></div>
             
             <div class="relative z-10">
                <div class="flex items-center justify-between mb-2">
                    <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">โหมดทั่วไป</p>
                    <div class="w-8 h-8 rounded-full bg-gray-200 flex items-center justify-center text-gray-500 text-xs font-bold shadow-sm">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                    </div>
                </div>
                
                <h3 class="text-lg font-black text-gray-800 leading-tight mb-2">
                    ผู้ใช้งานทั่วไป
                </h3>
                
                <p class="text-sm text-gray-500 mb-4">
                    คุณกำลังเข้าชมในฐานะบุคคลทั่วไป กรุณาเข้าสู่ระบบเพื่อลงทะเบียนกิจกรรมชุมนุม
                </p>
             </div>

             <div class="relative z-10 mt-auto pt-3 border-t border-dashed border-gray-100">
                 <button onclick="showView('login')" class="w-full compact-mobile-btn bg-gradient-to-r from-red-500 to-orange-500 text-white py-2 rounded-lg font-bold shadow-sm hover:from-red-600 hover:to-orange-600 transition text-sm whitespace-nowrap">
                    เข้าสู่ระบบ
                 </button>
             </div>
        `;
        return;
    }

    const u = State.user;

    // Booking status
    const isBooked = !!(u.booking && u.booking.table_id);

    // Look up club name
    let bookedClubName = '';
    if (isBooked && State.clubs) {
        const bookedClub = State.clubs.find(c => c.id == u.booking.table_id);
        bookedClubName = bookedClub ? bookedClub.name : 'กิจกรรมชุมนุม #' + u.booking.table_id;
    }

    // Fix level display — u.level may already contain "ม." prefix
    const levelDisplay = String(u.level || '').startsWith('ม.') ? u.level : 'ม.' + u.level;

    card.innerHTML = `
         <div class="absolute top-0 right-0 -mt-4 -mr-4 w-24 h-24 rounded-full ${isBooked ? 'bg-green-50' : 'bg-orange-50'} transition group-hover:scale-110"></div>
         
         <div class="relative z-10">
            <div class="flex items-center justify-between mb-2">
                <p class="student-profile-card__kicker text-xs font-bold ${isBooked ? 'text-green-600' : 'text-orange-600'} uppercase tracking-wider">ข้อมูลนักเรียน</p>
                <div class="w-8 h-8 rounded-full bg-gradient-to-br ${isBooked ? 'from-green-400 to-emerald-500' : 'from-orange-400 to-red-500'} flex items-center justify-center text-white text-xs font-bold shadow-sm">
                    ${esc(u.name.charAt(0))}
                </div>
            </div>
            
            <h3 class="student-profile-card__name text-lg font-black text-gray-800 leading-tight mb-1 no-ellipsis-inline" title="${esc(u.prefix)}${esc(u.name)}">
                ${esc(u.prefix)}${esc(u.name)}
            </h3>
            
             <div class="student-profile-card__meta student-meta-row flex items-center gap-2 text-xs text-gray-500 font-medium mb-3">
                 <span class="student-profile-card__chip student-meta-chip bg-orange-50 text-orange-700 px-1.5 py-0.5 rounded border border-orange-100">${esc(levelDisplay)}/${u.room}</span>
                 <span>เลขที่ ${u.number}</span>
                 <span>| ${u.student_id}</span>
             </div>
         </div>

         <div class="relative z-10 mt-auto pt-3 border-t border-dashed border-gray-100 space-y-3">
             ${isBooked ? `
                 <div class="flex items-center gap-2 bg-green-50 border border-green-200 rounded-xl px-3 py-2.5">
                     <div class="w-8 h-8 rounded-lg bg-green-100 flex items-center justify-center shrink-0">
                         <svg class="w-4 h-4 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                     </div>
                     <div class="min-w-0 flex-1">
                         <p class="student-profile-card__status-label text-[10px] font-bold text-green-600 uppercase tracking-wider">ลงทะเบียนแล้ว</p>
                         <p class="student-profile-card__status-value text-sm font-bold text-gray-800 no-ellipsis-inline" title="${esc(bookedClubName)}">${esc(bookedClubName)}</p>
                     </div>
                 </div>
                 <button onclick="openClubModal(${Number(u.booking.table_id)})"
                     class="w-full compact-mobile-btn flex items-center justify-center gap-2 px-4 py-2.5 bg-white border border-indigo-200 text-indigo-700 rounded-xl font-bold text-sm hover:bg-indigo-50 hover:border-indigo-300 transition-all duration-300 whitespace-nowrap">
                     <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                     \u0E14\u0E39\u0E23\u0E32\u0E22\u0E25\u0E30\u0E40\u0E2D\u0E35\u0E22\u0E14
                 </button>
                 ${(State.allowStudentCancel && State.isOpen) ? `
                 <button onclick="cancelBooking()" 
                     class="w-full compact-mobile-btn flex items-center justify-center gap-2 px-4 py-2.5 bg-gradient-to-r from-red-50 to-red-100 border border-red-200 text-red-600 rounded-xl font-bold text-sm hover:from-red-500 hover:to-red-600 hover:text-white hover:border-red-500 hover:shadow-lg hover:shadow-red-200 transition-all duration-300 group/btn whitespace-nowrap">
                     <svg class="w-4 h-4 transition-transform group-hover/btn:rotate-90 duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                     ยกเลิกการลงทะเบียน
                 </button>
                 ` : ``}
             ` : `
                 <div class="flex items-center gap-2 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2.5">
                     <div class="w-8 h-8 rounded-lg bg-amber-100 flex items-center justify-center shrink-0 animate-pulse">
                         <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                     </div>
                     <div>
                         <p class="student-profile-card__status-label text-[10px] font-bold text-amber-600 uppercase tracking-wider">ยังไม่ลงทะเบียน</p>
                         <p class="text-xs text-gray-500">เลือกกิจกรรมชุมนุมจากรายการด้านล่าง</p>
                     </div>
                 </div>
             `}
             <button onclick="handleLogout()"
                 class="index-student-logout w-full compact-mobile-btn flex items-center justify-center gap-2 px-4 py-2.5 bg-white border border-rose-200 text-rose-700 rounded-xl font-bold text-sm hover:bg-rose-50 hover:border-rose-300 transition-all duration-300 whitespace-nowrap">
                 <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                 ${LOGOUT_LABEL}
             </button>
         </div>
    `;
}

export function renderStats() {
    const container = document.getElementById('stats-grid');
    const clubs = State.clubs;

    if (!clubs) {
        container.className = 'col-span-1 md:col-span-2 lg:col-span-3 grid grid-cols-2 md:grid-cols-3 gap-3 sm:gap-4 animate-pulse';
        container.innerHTML = `
            <div class="h-24 bg-gray-100 rounded-2xl animate-pulse col-span-1"></div>
            <div class="h-24 bg-gray-100 rounded-2xl animate-pulse col-span-1"></div>
            <div class="h-24 bg-gray-100 rounded-2xl animate-pulse col-span-2 md:col-span-1"></div>
        `;
        return;
    }

    renderPublicCharts(clubs);

    const totalClubs = clubs.length;
    const totalSeats = clubs.reduce((sum, c) => sum + parseInt(c.max_seats), 0);
    const booked = clubs.reduce((sum, c) => sum + parseInt(c.student_count), 0);
    const unbooked = totalSeats - booked;

    container.className = 'col-span-1 md:col-span-2 lg:col-span-3 grid grid-cols-2 md:grid-cols-3 gap-3 sm:gap-4 h-full stats-grid-modern';
    container.innerHTML = `
        <div class="stats-card-modern stats-card-modern--clubs relative overflow-hidden rounded-2xl p-4 sm:p-5 text-white shadow-lg h-full min-h-[126px] sm:min-h-[150px]">
        <div class="stats-card-modern__bg-icon stats-card-modern__bg-icon--clubs" aria-hidden="true">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
        </div>
             <div class="relative z-10 flex flex-col h-full justify-between">
                <div>
                    <p class="stats-card-modern__label text-[11px] sm:text-xs font-bold text-orange-100 uppercase tracking-wider mb-1">ชุมนุมที่เปิดรับ</p>
                    <h3 class="stats-card-modern__value text-3xl sm:text-4xl font-black text-white tracking-tight">${totalClubs}</h3>
                    <p class="stats-card-modern__unit text-orange-100 text-xs sm:text-sm mt-0.5 font-semibold">กิจกรรม</p>
                </div>
                <div class="flex items-center justify-end mt-3">
                    <div class="w-9 h-9 sm:w-10 sm:h-10 bg-white/20 rounded-xl flex items-center justify-center border border-white/30">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                    </div>
                </div>
             </div>
        </div>

        <div class="stats-card-modern stats-card-modern--seats relative overflow-hidden rounded-2xl p-4 sm:p-5 text-white shadow-lg h-full min-h-[126px] sm:min-h-[150px]">
        <div class="stats-card-modern__bg-icon stats-card-modern__bg-icon--seats" aria-hidden="true">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M9 12l2 2 4-4m5 2a8 8 0 11-16 0 8 8 0 0116 0z"></path></svg>
        </div>
             <div class="relative z-10 flex flex-col h-full justify-between">
                <div>
                    <p class="stats-card-modern__label text-[11px] sm:text-xs font-bold text-yellow-50 uppercase tracking-wider mb-1">ที่นั่งว่างทั้งหมด</p>
                    <h3 class="stats-card-modern__value text-3xl sm:text-4xl font-black text-white tracking-tight">${unbooked}</h3>
                    <p class="stats-card-modern__unit text-yellow-50 text-xs sm:text-sm mt-0.5 font-semibold">จาก ${totalSeats} ที่นั่ง</p>
                </div>
                <div class="flex items-center justify-end mt-3">
                    <div class="w-9 h-9 sm:w-10 sm:h-10 bg-white/20 rounded-xl flex items-center justify-center border border-white/30">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                </div>
             </div>
        </div>

        <div class="stats-card-modern stats-card-modern--booked col-span-2 md:col-span-1 relative overflow-hidden rounded-2xl p-4 sm:p-5 text-white shadow-lg h-full min-h-[126px] sm:min-h-[150px]">
        <div class="stats-card-modern__bg-icon stats-card-modern__bg-icon--booked" aria-hidden="true">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
        </div>
             <div class="relative z-10 flex flex-col h-full justify-between">
                <div>
                    <p class="stats-card-modern__label text-[11px] sm:text-xs font-bold text-emerald-50 uppercase tracking-wider mb-1">ลงทะเบียนแล้ว</p>
                    <h3 class="stats-card-modern__value text-3xl sm:text-4xl font-black text-white tracking-tight">${booked}</h3>
                    <p class="stats-card-modern__unit text-emerald-50 text-xs sm:text-sm mt-0.5 font-semibold">คน</p>
                </div>
                <div class="flex items-center justify-end mt-3">
                    <div class="w-9 h-9 sm:w-10 sm:h-10 bg-white/20 rounded-xl flex items-center justify-center border border-white/30">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                    </div>
                </div>
             </div>
         </div>
    `;
}




function parseRequiredLevels(levelRequired) {
    const raw = String(levelRequired || '').trim();
    if (!raw || raw.toLowerCase() === 'all') return [];
    return raw
        .split(/[|,]/)
        .map((v) => String(v || '').trim())
        .filter(Boolean);
}

function isClubLevelCompatibleForCurrentUser(club) {
    if (!club) return false;
    if (!State.user || State.user.type !== 'student') return true;
    const requiredLevels = parseRequiredLevels(club.level_required);
    if (requiredLevels.length === 0) return true;
    const currentUserLevel = normalizeLevel(State.user.level || '');
    return requiredLevels.some((lv) => normalizeLevel(lv) === currentUserLevel);
}

function formatRequiredLevelLabel(levelRequired) {
    const levels = parseRequiredLevels(levelRequired);
    if (levels.length === 0) return 'ทุกระดับชั้น';
    return levels
        .map((lv) => {
            const normalized = normalizeLevel(lv);
            if (/^[1-6]$/.test(normalized)) {
                return `ม.${normalized}`;
            }
            return lv;
        })
        .join(', ');
}

function renderClubCard(c, index) {
    const clubId = Number(c.id || 0);
    const maxSeatsRaw = Number(c.max_seats || 0);
    const maxSeats = Number.isFinite(maxSeatsRaw) ? Math.max(0, maxSeatsRaw) : 0;

    const studentCountRaw = Number(c.student_count || 0);
    const studentCount = Number.isFinite(studentCountRaw) ? Math.max(0, studentCountRaw) : 0;
    const safeStudentCount = maxSeats > 0 ? Math.min(studentCount, maxSeats) : studentCount;
    const remainingSeats = Math.max(0, maxSeats - safeStudentCount);
    const seatPercent = maxSeats > 0
        ? Math.max(0, Math.min(100, Math.round((safeStudentCount / maxSeats) * 100)))
        : 0;
    const nearFullThreshold = maxSeats > 0
        ? Math.max(2, Math.ceil(maxSeats * 0.2))
        : 0;

    const isFull = Boolean(c.is_full) || (maxSeats > 0 && safeStudentCount >= maxSeats);
    const booking = State.user && State.user.booking ? State.user.booking : null;
    const myBookedClubId = booking ? Number(booking.table_id || booking.club_id || 0) : 0;
    const hasBooking = myBookedClubId > 0;
    const isMyClub = hasBooking && myBookedClubId === clubId;

    const levelCompatible = isClubLevelCompatibleForCurrentUser(c);

    const canBook = Boolean(
        State.user
        && State.user.type === 'student'
        && State.isOpen
        && !hasBooking
        && !isFull
        && levelCompatible
    );
    const seatStateClass = isFull
        ? 'club-seat-state-full'
        : (remainingSeats <= nearFullThreshold ? 'club-seat-state-near' : 'club-seat-state-open');
    const seatStateText = isFull
        ? '\u0E40\u0E15\u0E47\u0E21\u0E41\u0E25\u0E49\u0E27'
        : (remainingSeats <= nearFullThreshold
            ? '\u0E43\u0E01\u0E25\u0E49\u0E40\u0E15\u0E47\u0E21'
            : `\u0E27\u0E48\u0E32\u0E07 ${remainingSeats} \u0E17\u0E35\u0E48`);

    let statusText = 'เปิดรับสมัคร';
    let statusClass = 'club-status-open';
    if (isMyClub) {
        statusText = 'ชุมนุมของฉัน';
        statusClass = 'club-status-my';
    } else if (!State.isOpen) {
        statusText = 'ปิดรับ';
        statusClass = 'club-status-closed';
    } else if (isFull) {
        statusText = 'เต็ม';
        statusClass = 'club-status-full';
    } else if (hasBooking) {
        statusText = 'ลงทะเบียนแล้ว';
        statusClass = 'club-status-booked';
    } else if (!levelCompatible) {
        statusText = 'ไม่ตรงระดับชั้น';
        statusClass = 'club-status-level';
    }

    const progressClass = isMyClub
        ? 'club-seat-fill--my'
        : (isFull ? 'club-seat-fill--full' : 'club-seat-fill--open');
    const teacherNames = splitTeacherNames(c.teacher_name);
    const teacherPreview = teacherNames[0] || '-';
    const teacherExtraCount = Math.max(0, teacherNames.length - 1);
    const detailsPageUrl = `club.php?id=${clubId}`;
    const statusIconHtml = statusClass === 'club-status-open'
        ? `
                            <span class="club-status-pill__icon" aria-hidden="true">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M5 13l4 4L19 7"></path>
                                </svg>
                            </span>
                        `
        : '';
    const statusPillHtml = statusClass === 'club-status-booked'
        ? ''
        : `
                        <span class="shrink-0 club-status-pill ${statusClass}">
                            ${statusIconHtml}
                            <span class="club-status-pill__text">${statusText}</span>
                        </span>
                    `;
    const quickRegisterBtnHtml = canBook
        ? `
                    <button
                        type="button"
                        class="club-quick-book-btn"
                        onclick="event.stopPropagation(); openClubModal(${clubId})"
                    >
                        <span>\u0E25\u0E07\u0E17\u0E30\u0E40\u0E1A\u0E35\u0E22\u0E19\u0E17\u0E31\u0E19\u0E17\u0E35</span>
                        <svg class="club-quick-book-btn__icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </button>
                `
        : '';

    return `
        <article
            id="club-card-${clubId}"
            data-club-id="${clubId}"
            class="table-card club-card-modern club-card-flat p-3 h-full ${isMyClub ? 'club-card-modern--my' : ''}"
            style="animation-delay: ${Math.min(index * 25, 220)}ms;"
            role="button"
            tabindex="0"
            aria-label="Open club details"
            onclick="openClubModal(${clubId})"
            onkeydown="handleClubCardKeydown(event, ${clubId})"
        >
            <div class="club-card-flat__summary">
                <div class="club-main">
                    <div class="club-card-top">
                        <div class="min-w-0 flex-1">
                            <p class="club-card-kicker">ชุมนุม #${clubId}</p>
                            <h3 class="club-card-title">${esc(c.name || '-')}</h3>
                        </div>
                        ${statusPillHtml}
                    </div>
                    <div class="club-main__meta">
                        <p class="club-main__meta-item">
                            <span class="club-main__meta-icon" aria-hidden="true">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5V9H2v11h5m10 0v-5a3 3 0 00-6 0v5m6 0H7"></path>
                                </svg>
                            </span>
                            <span class="club-main__meta-value">${esc(teacherPreview)}${teacherExtraCount > 0 ? ` (+${teacherExtraCount})` : ''}</span>
                        </p>
                        <p class="club-main__meta-item">
                            <span class="club-main__meta-icon" aria-hidden="true">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422A12.083 12.083 0 0118 14.5c0 1.696.35 3.31.98 4.774L12 22l-6.98-2.726A11.965 11.965 0 016 14.5c0-1.39-.236-2.726-.66-3.922L12 14z"></path>
                                </svg>
                            </span>
                            <span class="club-main__meta-value">${esc(formatRequiredLevelLabel(c.level_required))}</span>
                        </p>
                        <p class="club-main__meta-item">
                            <span class="club-main__meta-icon" aria-hidden="true">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a2 2 0 01-2.828 0L6.343 16.657a8 8 0 1111.314 0z"></path>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                </svg>
                            </span>
                            <span class="club-main__meta-value">${esc(c.place || '-')}</span>
                        </p>
                    </div>
                </div>

                <div class="club-summary">
                    <div class="club-summary__numbers">
                        <span class="club-summary__registered">${safeStudentCount}/${maxSeats}</span>
                    </div>
                    <div class="club-seat-track">
                        <div class="club-seat-fill ${progressClass}" style="width: ${seatPercent}%;"></div>
                    </div>
                    <span class="club-seat-state-badge ${seatStateClass}">${seatStateText}</span>
                    <a
                        href="${detailsPageUrl}"
                        class="mt-3 inline-flex items-center justify-center rounded-full border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-700 transition hover:border-slate-300 hover:bg-slate-50"
                        onclick="event.stopPropagation()"
                    >
                        เปิดหน้ารายละเอียด
                    </a>
                    ${quickRegisterBtnHtml}
                </div>
            </div>

        </article>
    `;
}
window.handleClubCardKeydown = function (event, clubId) {
    if (!event) return;
    const interactiveTarget = event.target && typeof event.target.closest === 'function'
        ? event.target.closest('button, a, input, textarea, select, [role="button"]')
        : null;
    if (interactiveTarget && interactiveTarget !== event.currentTarget) return;
    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        openClubModal(clubId);
    }
};

window.setClubFilter = function (filter) {
    State.activeFilter = filter;

    // Update UI
    document.querySelectorAll('.filter-btn').forEach(btn => {
        if (btn.dataset.filter === filter) {
            btn.className = 'filter-btn mobile-filter-btn club-filter-pill club-filter-pill--active px-4 py-1.5 rounded-full text-sm font-medium transition bg-orange-500 text-white shadow-md shadow-orange-200 transform hover:-translate-y-0.5 whitespace-nowrap';
        } else {
            btn.className = 'filter-btn mobile-filter-btn club-filter-pill px-4 py-1.5 rounded-full text-sm font-medium transition bg-white text-gray-600 border border-gray-200 hover:bg-gray-50 hover:border-gray-300 whitespace-nowrap';
        }
    });

    renderClubGrid();
};

export function renderClubGrid() {
    const container = document.getElementById('table-grid-container');
    try {
        // Use Global State for Query (Synced by main.js)
        const query = (State.searchQuery || '').trim().toLowerCase();
        const activeFilter = State.activeFilter || 'all';

        let clubs = State.clubs;
        // ... (loading logic) ...

        const myLevel = State.user ? State.user.level : null;

        const filteredClubs = clubs.filter(c => {
            const userLvl = myLevel ? normalizeLevel(myLevel) : null;
            const reqLevel = c.level_required || 'all';

            // 1. Search Filter (Priority)
            if (query) {
                const name = (c.name || '').toLowerCase();
                const teacher = (c.teacher_name || '').toLowerCase();
                const id = String(c.id);
                if (!name.includes(query) && !teacher.includes(query) && !id.includes(query)) return false;
            }

            // 2. Filter: "Available"
            if (activeFilter === 'available') {
                if (c.student_count >= c.max_seats) return false;
            }

            // 3. Filter: "My Level" (Strict)
            if (activeFilter === 'my_level' && userLvl) {
                if (reqLevel !== 'all') {
                    const allowed = reqLevel.split(',').some(r => normalizeLevel(r) === userLvl);
                    if (!allowed) return false;
                }
            }

            // Note: If activeFilter is 'all', we show everything (even incompatible levels).

            return true;
        });

        const resultsMetaEl = document.getElementById('club-results-meta');
        if (resultsMetaEl) {
            const totalCount = Array.isArray(clubs) ? clubs.length : 0;
            const visibleCount = filteredClubs.length;
            resultsMetaEl.textContent = `แสดง ${visibleCount} จาก ${totalCount} ชุมนุม`;
            resultsMetaEl.classList.toggle('club-results-meta--empty', visibleCount === 0);
        }

        if (filteredClubs.length === 0) {
            container.innerHTML = `
                <div class="club-empty-state col-span-full text-center py-12 bg-white/90 border border-dashed border-gray-300 rounded-3xl backdrop-blur-sm">
                    <div class="w-14 h-14 bg-orange-50 text-orange-500 rounded-full flex items-center justify-center mx-auto mb-3 text-2xl">&#128269;</div>
                    <h3 class="text-base sm:text-lg font-bold text-gray-700">ไม่พบกิจกรรมที่ค้นหา</h3>
                    <p class="text-sm text-gray-500 mt-1">ลองเปลี่ยนคำค้นหา หรือเปลี่ยนตัวกรองด้านบน</p>
                </div>`;
            return;
        }

        // Smart Update Logic
        const processedCards = new Set();
        let newCardsHTML = '';

        // Check if we already have the grid inner container
        let gridInner = document.getElementById('club-grid-inner');

        // If we don't have the grid inner, OR if the container has something else (like loading/error), we reset.
        // We check if container has children but NOT our grid.
        if (!gridInner) {
            container.innerHTML = `
                <div class="grid club-grid-responsive gap-1 sm:gap-2 pb-10" id="club-grid-inner">
                </div>
            `;
            gridInner = document.getElementById('club-grid-inner');
        }

        if (gridInner) {
            // Ensure stale class from previous renders (e.g. grid-cols-1) is replaced.
            gridInner.className = 'grid club-grid-responsive gap-1 sm:gap-2 pb-10';
        }

        filteredClubs.forEach((c, index) => {
            const cardId = `club-card-${c.id}`;
            processedCards.add(cardId);

            const existingEl = document.getElementById(cardId);
            if (existingEl) {
                updateClubCardDOM(c, existingEl, index);
            } else {
                newCardsHTML += renderClubCard(c, index);
            }
        });

        // Remove stale cards
        Array.from(gridInner.children).forEach(child => {
            if (child.id.startsWith('club-card-') && !processedCards.has(child.id)) {
                child.remove();
            }
        });

        // Append new cards
        if (newCardsHTML) {
            gridInner.insertAdjacentHTML('beforeend', newCardsHTML);
        }
    } catch (err) {
        console.error('Render Error:', err);
        container.innerHTML = `<div class="col-span-full text-center text-red-500 py-10">เกิดข้อผิดพลาดในการแสดงผล: ${err.message}</div>`;
    }
}

export function updateClubCardDOM(c, el, index) {
    const wrapper = document.createElement('div');
    wrapper.innerHTML = renderClubCard(c, index).trim();
    const next = wrapper.firstElementChild;
    if (next) {
        el.replaceWith(next);
    }
}

export async function openClubModal(clubId) {
    const c = State.clubs ? State.clubs.find(x => Number(x.id) === Number(clubId)) : null;
    if (!c) return;

    State.selectedClub = Number(clubId);
    const isMyClub = State.user && State.user.booking && (parseInt(State.user.booking.table_id) === c.id || parseInt(State.user.booking.club_id) === c.id);
    const hasBooking = Boolean(State.user && State.user.booking);
    const levelCompatible = isClubLevelCompatibleForCurrentUser(c);
    const isFull = Boolean(c.is_full) || (Number(c.max_seats || 0) > 0 && Number(c.student_count || 0) >= Number(c.max_seats || 0));

    const modalTitleEl = document.getElementById('modal-title') || document.getElementById('modal-club-name');
    if (modalTitleEl) {
        modalTitleEl.innerHTML = `${esc(c.name)} <span class="text-sm text-orange-500 font-medium">(${c.student_count}/${c.max_seats})</span>`;
    }
    const remaining = Math.max(0, Number(c.max_seats || 0) - Number(c.student_count || 0));
    const modalSeatInfoEl = document.getElementById('modal-seat-info');
    if (modalSeatInfoEl) {
        modalSeatInfoEl.innerHTML = `ที่นั่งว่าง ${remaining} จาก ${Number(c.max_seats || 0)} ที่`;
    }

    const body = document.getElementById('modal-body');

    // Basic Info (Always available from lightweight list)
    let html = `
        <div class="club-modal-content">
            <div class="club-modal-section club-modal-section--description">
                <p class="club-modal-section-title">รายละเอียดกิจกรรม</p>
                <p class="club-modal-description">${esc(c.description || 'ไม่มีรายละเอียด')}</p>
            </div>
            <div class="club-modal-info-grid">
                <div class="club-modal-info-card">
                    <p class="club-modal-info-label">สถานที่</p>
                    <p class="club-modal-info-value">${esc(c.place)}</p>
                </div>
                <div class="club-modal-info-card">
                    <p class="club-modal-info-label">ครูที่ปรึกษา</p>
                    <div class="club-modal-info-value club-modal-info-value--multiline">${renderTeacherNamesMultiline(c.teacher_name, 'mb-0.5 last:mb-0')}</div>
                </div>
            </div>
        </div>
    `;

    // Placeholder for Student List (Loading State)
    html += `<div id="modal-student-list-container" class="club-modal-section">
        <h4 class="club-modal-section-title mb-2">รายชื่อนักเรียนที่ลงทะเบียน</h4>
        <div class="club-modal-loading text-center py-6 animate-pulse">
            กำลังโหลดรายชื่อ...
        </div>
    </div>`;

    // Buttons
    const canBook = Boolean(
        State.user
        && State.user.type === 'student'
        && State.isOpen
        && !hasBooking
        && !isFull
        && levelCompatible
    );

    if (isMyClub) {
        const canCancelBooking = State.allowStudentCancel && State.isOpen;
        if (canCancelBooking) {
            html += `
                <div class="club-modal-action-zone">
                    <button id="cancel-booking-btn" onclick="cancelBooking()" class="club-modal-action-btn club-modal-action-btn--danger w-full py-3 rounded-xl font-bold transition flex items-center justify-center">
                        <span class="flex items-center gap-2">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                            ยกเลิกการลงทะเบียน
                        </span>
                    </button>
                </div>
            `;
        }
    } else if (canBook) {
        html += `
            <div class="club-modal-action-zone">
                <button id="confirm-booking-btn" onclick="confirmBooking()" class="club-modal-action-btn club-modal-action-btn--primary w-full py-3 rounded-xl font-bold transition flex items-center justify-center shine-effect">
                    ยืนยันการลงทะเบียน
                </button>
            </div>
        `;
    }

    if (!State.user) {
        html += `<div class="text-center mt-4 p-4 bg-gray-50 rounded-lg border border-dashed border-gray-300">
            <p class="text-sm text-gray-500 mb-3">กรุณาเข้าสู่ระบบเพื่อทำการลงทะเบียน</p>
            <button onclick="closeClubModal(); showView('login');" class="bg-gradient-to-r from-red-500 to-orange-500 text-white px-6 py-2 rounded-lg font-bold hover:from-red-600 hover:to-orange-600 shadow-md transition">เข้าสู่ระบบ</button>
        </div>`;
    }

    body.innerHTML = html;
    document.getElementById('table-modal').classList.remove('hidden');
    lockBackgroundScroll();

    // Fetch Full Details (Students)
    try {
        const res = await apiFetch(`api/club_details.php?id=${clubId}`);
        if (res.success && res.club && State.selectedClub === Number(clubId)) {
            renderStudentListInModal(res.club);
        }
    } catch (err) {
        const container = document.getElementById('modal-student-list-container');
        if (container) container.innerHTML = '<div class="text-center text-red-500 py-4">โหลดข้อมูลไม่สำเร็จ</div>';
    }
}

function renderStudentListInModal(c) {
    const container = document.getElementById('modal-student-list-container');
    if (!container) return;

    let html = `<h4 class="club-modal-section-title mb-2">รายชื่อนักเรียนที่ลงทะเบียน (${c.student_count}/${c.max_seats})</h4>`;

    if (c.students && c.students.length > 0) {
        html += '<ul class="club-modal-list custom-scrollbar">';
        c.students.forEach((s, i) => {
            const isMe = State.user && s.student_id === State.user.student_id;
            const highlight = isMe ? 'is-me' : '';
            html += `<li class="club-modal-list-item ${highlight}">
                <div class="club-modal-list-main">
                    <span class="club-modal-rank">${i + 1}</span>
                    <div class="min-w-0">
                        <span class="club-modal-name ${isMe ? 'club-modal-name--me' : ''}">${esc(s.prefix)}${esc(s.name)} ${isMe ? '(ฉัน)' : ''}</span>
                    </div>
                </div>
                <span class="club-modal-meta">${esc(s.level)}/${s.room}</span>
            </li>`;
        });
        html += '</ul>';
    } else {
        html += '<div class="club-modal-empty text-center py-4 text-sm">ยังไม่มีผู้ลงทะเบียน</div>';
    }

    html += renderAttendancePanelInModal(c);

    container.innerHTML = html;
}

function normalizeAttendanceStatus(value) {
    const raw = String(value || '').trim().toLowerCase();
    if (raw === 'late') return 'present';
    if (raw === 'present' || raw === 'leave' || raw === 'absent') return raw;
    return 'pending';
}

function formatAttendanceDate(value) {
    const raw = String(value || '').trim();
    if (!raw) return '-';
    const d = new Date(`${raw}T00:00:00`);
    if (Number.isNaN(d.getTime())) return raw;
    return d.toLocaleDateString('th-TH', { day: '2-digit', month: 'short', year: 'numeric' });
}

function attendanceBadge(statusRaw) {
    const status = normalizeAttendanceStatus(statusRaw);
    if (status === 'present') {
        return '<span class="px-2 py-0.5 rounded-full text-xs font-bold border bg-emerald-100 text-emerald-700 border-emerald-200">มา</span>';
    }
    if (status === 'leave') {
        return '<span class="px-2 py-0.5 rounded-full text-xs font-bold border bg-amber-100 text-amber-700 border-amber-200">ลา</span>';
    }
    if (status === 'absent') {
        return '<span class="px-2 py-0.5 rounded-full text-xs font-bold border bg-rose-100 text-rose-700 border-rose-200">ขาด</span>';
    }
    return '<span class="px-2 py-0.5 rounded-full text-xs font-bold border bg-gray-100 text-gray-600 border-gray-200">ยังไม่เช็ค</span>';
}

function renderAttendancePanelInModal(c) {
    const att = c && c.attendance ? c.attendance : null;
    if (!att || !att.can_view) return '';

    const summary = att.summary || {};
    const latestStats = att.latest_stats || {};
    const myRecent = Array.isArray(att.my_recent) ? att.my_recent : [];
    const membersLatest = Array.isArray(att.members_latest) ? att.members_latest : [];
    const latestDateLabel = att.latest_date ? formatAttendanceDate(att.latest_date) : 'ยังไม่มีข้อมูล';
    const presentRate = Number(summary.present_rate || 0).toFixed(2);

    let html = `
        <div class="club-modal-section club-modal-section--attendance">
            <div>
                <h4 class="club-modal-section-title mb-2">สถิติการมาเรียนของฉัน</h4>
                <div class="club-attendance-kpi-grid">
                    <div class="club-attendance-kpi club-attendance-kpi--present">
                        <p class="text-[11px] text-emerald-700">มา</p>
                        <p class="text-lg font-bold text-emerald-800">${Number(summary.present_days || 0)}</p>
                    </div>
                    <div class="club-attendance-kpi club-attendance-kpi--leave">
                        <p class="text-[11px] text-amber-700">ลา</p>
                        <p class="text-lg font-bold text-amber-800">${Number(summary.leave_days || 0)}</p>
                    </div>
                    <div class="club-attendance-kpi club-attendance-kpi--absent">
                        <p class="text-[11px] text-rose-700">ขาด</p>
                        <p class="text-lg font-bold text-rose-800">${Number(summary.absent_days || 0)}</p>
                    </div>
                    <div class="club-attendance-kpi club-attendance-kpi--rate">
                        <p class="text-[11px] text-indigo-700">มาเรียน%</p>
                        <p class="text-lg font-bold text-indigo-800">${presentRate}%</p>
                    </div>
                </div>
                <p class="club-attendance-total text-xs mt-2">รวมวันที่ถูกเช็คชื่อ: <span class="font-semibold">${Number(summary.total_days || 0)}</span> วัน</p>
            </div>

            <div>
                <h5 class="club-modal-subtitle">สถานะล่าสุดของสมาชิก (${latestDateLabel})</h5>
                <div class="club-attendance-summary text-xs mb-2">
                    <span class="text-emerald-700 font-semibold">มา ${Number(latestStats.present || 0)}</span>
                    • <span class="text-amber-700 font-semibold">ลา ${Number(latestStats.leave || 0)}</span>
                    • <span class="text-rose-700 font-semibold">ขาด ${Number(latestStats.absent || 0)}</span>
                    • <span class="text-gray-600 font-semibold">ยังไม่เช็ค ${Number(latestStats.pending || 0)}</span>
                </div>
    `;

    if (membersLatest.length > 0) {
        html += '<ul class="club-modal-list club-modal-list--attendance custom-scrollbar">';
        membersLatest.forEach((m, i) => {
            const isMe = Boolean(m.is_me);
            const rowClass = isMe ? 'is-me' : '';
            html += `<li class="club-modal-list-item ${rowClass}">
                <div class="min-w-0">
                    <p class="club-modal-name ${isMe ? 'club-modal-name--me' : ''}">
                        ${i + 1}. ${esc(m.prefix || '')}${esc(m.name || '')} ${isMe ? '(ฉัน)' : ''}
                    </p>
                    <p class="club-modal-meta">${esc(m.level || '')}/${Number(m.room || 0)} | เลขที่ ${Number(m.number || 0)}</p>
                </div>
                <div class="ml-2 shrink-0">${attendanceBadge(m.status)}</div>
            </li>`;
        });
        html += '</ul>';
    } else {
        html += '<div class="club-modal-empty text-center py-3 text-sm">ยังไม่มีข้อมูลการเช็คชื่อ</div>';
    }

    html += '<h5 class="club-modal-subtitle mt-3">ประวัติการเช็คชื่อของฉันล่าสุด</h5>';
    if (myRecent.length > 0) {
        html += '<ul class="club-modal-list club-modal-list--history custom-scrollbar">';
        myRecent.forEach((row) => {
            html += `<li class="club-modal-list-item">
                <span class="club-modal-meta">${formatAttendanceDate(row.date)}</span>
                ${attendanceBadge(row.status)}
            </li>`;
        });
        html += '</ul>';
    } else {
        html += '<div class="club-modal-empty text-center py-3 text-sm">ยังไม่มีประวัติการเช็คชื่อของฉัน</div>';
    }

    html += `
            </div>
        </div>
    `;

    return html;
}
export async function closeClubModal() {
    State.selectedClub = null;
    const modal = document.getElementById('table-modal');
    if (modal) modal.classList.add('hidden');
    unlockBackgroundScroll();
}

async function refreshAfterBookingAction(versionHint = 0) {
    const versionNum = Number.isFinite(Number(versionHint)) ? Number(versionHint) : 0;
    const sessionUrl = versionNum > 0
        ? `api/session.php?v=${encodeURIComponent(String(versionNum))}`
        : 'api/session.php';
    const clubsUrl = versionNum > 0
        ? `api/clubs.php?v=${encodeURIComponent(String(Math.max(0, versionNum - 1)))}`
        : 'api/clubs.php';

    const [sessionData, clubsData] = await Promise.all([
        apiFetch(sessionUrl, { skipAuthReload: true }),
        apiFetch(clubsUrl)
    ]);

    if (sessionData && sessionData.success) {
        State.csrfToken = sessionData.csrf_token || State.csrfToken;
        if (sessionData.logged_in && sessionData.user) {
            State.user = sessionData.user;
        }
    }

    if (clubsData && clubsData.success) {
        State.isOpen = clubsData.is_open !== false;
        State.isEnabled = clubsData.is_enabled !== false;
        State.allowStudentCancel = clubsData.allow_student_cancel !== false;
        State.startDatetime = clubsData.start_datetime || '';
        State.endDatetime = clubsData.end_datetime || '';
        if (Number.isFinite(Number(clubsData.version))) {
            State.bookingVersion = Number(clubsData.version);
        }

        if (!clubsData.unchanged) {
            State.clubs = clubsData.clubs;
            State.stats = clubsData.stats;
            State.lastStatsStr = JSON.stringify(clubsData.stats || {});
            renderStats();
            renderClubGrid();
        }
    }

    renderHeader();
    renderBanners();
    renderStudentInfo();
}

export async function confirmBooking() {
    if (!State.selectedClub) return;

    const c = State.clubs.find(x => x.id === State.selectedClub);
    if (!c) return;

    const isFull = Boolean(c.is_full) || (Number(c.max_seats || 0) > 0 && Number(c.student_count || 0) >= Number(c.max_seats || 0));
    const levelCompatible = isClubLevelCompatibleForCurrentUser(c);
    if (!State.isOpen) {
        await Swal.fire('ขออภัย', 'ระบบปิดการลงทะเบียนแล้ว', 'info');
        return;
    }
    if (isFull) {
        await Swal.fire('ขออภัย', 'กิจกรรมนี้เต็มแล้ว', 'info');
        return;
    }
    if (!levelCompatible) {
        await Swal.fire('ขออภัย', `กิจกรรมนี้สำหรับ ${formatRequiredLevelLabel(c.level_required)} เท่านั้น`, 'info');
        return;
    }

    const result = await Swal.fire({
        title: 'ยืนยันการลงทะเบียน?',
        text: `คุณต้องการลงทะเบียนเข้าร่วม "${c ? c.name : 'กิจกรรมนี้'}" ใช่หรือไม่?`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'ยืนยันการลงทะเบียน',
        cancelButtonText: 'ยกเลิก',
        confirmButtonColor: '#f97316',
        cancelButtonColor: '#d1d5db'
    });

    if (result.isConfirmed) {
        const btn = document.getElementById('confirm-booking-btn') || { disabled: false, innerHTML: '' };
        const originalText = btn ? btn.innerHTML : '';
        if (btn) btn.disabled = true;
        btn.innerHTML = '<span class="spinner-sm border-white"></span> กำลังบันทึก...';

        const data = await apiFetch('api/action_booking.php', {
            method: 'POST',
            body: JSON.stringify({
                action: 'book',
                club_id: State.selectedClub
            }),
        });

        if (data.success) {
            await Swal.fire('สำเร็จ!', 'ลงทะเบียนเรียบร้อยแล้ว', 'success');
            await closeClubModal();
            await refreshAfterBookingAction(data.version || 0);
        } else {
            Swal.fire('ขออภัย', data.message || 'ไม่สามารถลงทะเบียนได้', 'error');
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    }
}

export async function cancelBooking(clubId = null) {
    if (!State.allowStudentCancel) {
        await Swal.fire('ปิดการยกเลิก', 'ผู้ดูแลระบบปิดการยกเลิกด้วยตนเอง', 'info');
        return;
    }
    if (!State.isOpen) {
        await Swal.fire('Registration closed', 'Student self-cancel is allowed only during open registration period.', 'info');
        return;
    }
    const idToCancel = clubId || State.selectedClub || (State.user.booking ? State.user.booking.table_id : null);

    if (!idToCancel) return;

    const result = await Swal.fire({
        title: 'ยกเลิกการลงทะเบียน?',
        text: "คุณต้องการยกเลิกการลงทะเบียนกิจกรรมนี้ใช่หรือไม่?",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'ใช่, ยกเลิกเลย',
        cancelButtonText: 'ไม่, เก็บไว้ก่อน',
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#d1d5db'
    });

    if (result.isConfirmed) {
        // Find button if we are in modal or dashboard
        const btn = document.getElementById('cancel-booking-btn') || document.getElementById('cancel-booking-dashboard-btn');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-sm border-red-600"></span>';
        }

        const data = await apiFetch('api/action_booking.php', {
            method: 'POST',
            body: JSON.stringify({
                action: 'cancel',
                club_id: idToCancel
            }),
        });

        if (data.success) {
            await Swal.fire('ยกเลิกสำเร็จ', 'คุณสามารถเลือกกิจกรรมใหม่ได้', 'success');
            await closeClubModal();
            await refreshAfterBookingAction(data.version || 0);
        } else {
            Swal.fire('Error', data.message || 'เกิดข้อผิดพลาด', 'error');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = 'ยกเลิกการลงทะเบียน';
            }
        }
    }
}


