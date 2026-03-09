export const State = {
    user: null,          // User data (null = guest)
    csrfToken: '',       // CSRF token
    clubs: null,         // All clubs data (Array)
    stats: null,         // Statistics
    lastStatsStr: '',    // Cached stats hash for polling diff check
    bookingVersion: 0,   // Realtime version for lightweight polling
    lastFullSyncAt: 0,   // Last timestamp (ms) when full clubs payload was fetched
    isOpen: true,        // System open/closed status
    allowStudentCancel: true, // Student can cancel their own booking
    selectedClub: null,  // Selected club (for modal)
    selectedFriends: [], // Selected friends (unused but reserved)
    pollingInterval: null,   // polling timer ID
    pollingToken: 0,         // Polling generation guard
    realtimeClient: null,    // WebSocket manager instance
    heartbeatInterval: null, // heartbeat timer ID
    searchQuery: '',         // Global search query
    activeFilter: 'all',     // Active filter (all, my_level, available)
    prefetchedClubsData: null, // Initial clubs payload fetched in parallel with session check
    prefetchedClubsPromise: null, // In-flight prefetch promise used on first dashboard load
};
