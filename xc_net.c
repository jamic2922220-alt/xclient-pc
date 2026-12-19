/* =====================================================================
 *  O'yin paytida tarmoq va kadrlar barqarorligi (xclient_launcher.c ichiga #include qilinadi, xc_tune.c dan keyin).
 *  Hammasi faqat o'yin ochiq turganda; o'yin yopilsa (yoki launcher yiqilsa) Windows o'zi asl holiga qaytaradi.
 *   1) Wi-Fi: Windows har ~1 daqiqada atrofdagi tarmoqlarni qidiradi - shu paytda ping 100-300 ms ga sakraydi, o'q "tegmay qoladi".
 *      O'yin paytida qidiruv to'xtatiladi va "media streaming" rejimi yoqiladi (WlanSetInterface). Bu sozlama faqat launcher
 *      tutqichi ochiq turganda amal qiladi - tutqich yopilsa (o'yin tugadi, launcher yiqildi) Windows o'zi qaytaradi.
 *   2) Taymer: timeBeginPeriod(1) - Windows 7/8 va eski Windows 10 da butun tizim taymeri 1 ms (kadrlar tekis, fps_max aniq).
 *      Windows 10 2004+ / 11 da taymer har dasturga alohida - u yerda o'yin protsessiga Windows quvvat cheklovi (EcoQoS)
 *      o'chiriladi: o'yin taymeri va protsessori "orqa fon" deb sekinlashtirilmaydi.
 *   3) Lag aniqlagich: menyu serverga ulanganini aytadi (vcmd "nsrv IP:port"). Launcher har 2 s router (shlyuz) va internetga
 *      (1.1.1.1) ICMP ping, har 4 s serverga bitta A2S so'rov yuboradi, tarmoq kartasi orqali qancha yuklanayotganini o'lchaydi.
 *      Xulosa (lag yo'q / Wi-Fi-router / internet / server / internetni boshqa dastur band qilgan) saytga (nmon) - menyu ESC da ko'rsatadi.
 * ===================================================================== */
#include <icmpapi.h>
#pragma comment(lib, "winmm.lib")
#include <mmsystem.h>

/* ---------------- 1) Wi-Fi qidiruvi ---------------- */
typedef struct { GUID g; WCHAR d[256]; DWORD st; } XcWlanIf;            /* WLAN_INTERFACE_INFO */
typedef struct { DWORD n; DWORD idx; XcWlanIf it[1]; } XcWlanList;      /* WLAN_INTERFACE_INFO_LIST */
typedef DWORD (WINAPI *PWlanOpen)(DWORD, PVOID, PDWORD, PHANDLE);
typedef DWORD (WINAPI *PWlanEnum)(HANDLE, PVOID, XcWlanList **);
typedef DWORD (WINAPI *PWlanSet)(HANDLE, const GUID *, DWORD, DWORD, const PVOID, PVOID);
typedef VOID (WINAPI *PWlanFree)(PVOID);
typedef DWORD (WINAPI *PWlanClose)(HANDLE, PVOID);
#define XC_WLAN_BGSCAN 2      /* wlan_intf_opcode_background_scan_enabled */
#define XC_WLAN_STREAM 3      /* wlan_intf_opcode_media_streaming_mode */
static HANDLE g_wl = NULL; static PWlanClose pWlanClose = NULL;
static volatile LONG g_wifi = 0, g_wifi_fix = 0;                        /* Wi-Fi orqali ulangan; qidiruv to'xtatildi (interfeyslar soni) */
static void wifi_on(void)
{
    HMODULE m = LoadLibraryW(L"wlanapi.dll");                             /* XP da (yoki Wi-Fi xizmati yo'q) - bo'lmaydi */
    if (!m) return;
    PWlanOpen o = (PWlanOpen)GetProcAddress(m, "WlanOpenHandle");
    PWlanEnum e = (PWlanEnum)GetProcAddress(m, "WlanEnumInterfaces");
    PWlanSet s = (PWlanSet)GetProcAddress(m, "WlanSetInterface");
    PWlanFree f = (PWlanFree)GetProcAddress(m, "WlanFreeMemory");
    pWlanClose = (PWlanClose)GetProcAddress(m, "WlanCloseHandle");
    DWORD ver = 0; XcWlanList *l = NULL;
    if (!o || !e || !s || !f || !pWlanClose || o(2, NULL, &ver, &g_wl) != ERROR_SUCCESS) { g_wl = NULL; return; }
    if (e(g_wl, NULL, &l) == ERROR_SUCCESS && l) {
        for (DWORD i = 0; i < l->n && i < 8; i++) {
            if (l->it[i].st != 1) continue;                               /* wlan_interface_state_connected */
            InterlockedExchange(&g_wifi, 1);
            if (!o_tune) continue;                                        /* "O'yin uchun Windows'ni moslash" o'chiq - faqat aniqlaymiz */
            BOOL off = FALSE, on = TRUE; int ok = 0;
            if (s(g_wl, &l->it[i].g, XC_WLAN_BGSCAN, sizeof(off), (const PVOID)&off, NULL) == ERROR_SUCCESS) ok = 1;
            if (s(g_wl, &l->it[i].g, XC_WLAN_STREAM, sizeof(on), (const PVOID)&on, NULL) == ERROR_SUCCESS) ok = 1;
            if (ok) InterlockedIncrement(&g_wifi_fix);
        }
        f(l);
    }
}
static void wifi_off(void)
{
    if (g_wl && pWlanClose) pWlanClose(g_wl, NULL);                       /* tutqich yopildi - Windows qidiruvni o'zi qaytaradi */
    g_wl = NULL;
}

/* ---------------- 2) taymer va quvvat cheklovi ---------------- */
typedef BOOL (WINAPI *PSetProcInfo)(HANDLE, int, LPVOID, DWORD);
typedef struct { ULONG ver, mask, state; } XcPowThr;                    /* PROCESS_POWER_THROTTLING_STATE */
static BOOL g_tper = FALSE, g_tper_was = FALSE; static volatile LONG g_ecoff = 0;
static void timer_on(HANDLE game)
{
    if (!o_tune) return;
    if (timeBeginPeriod(1) == TIMERR_NOERROR) g_tper = g_tper_was = TRUE;
    PSetProcInfo f = (PSetProcInfo)GetProcAddress(GetModuleHandleW(L"kernel32.dll"), "SetProcessInformation");   /* Windows 8+ */
    if (!f || !game) return;
    XcPowThr t = { 1, 0x1 | 0x4, 0 };                                     /* EXECUTION_SPEED | IGNORE_TIMER_RESOLUTION, holat 0 - cheklanmaydi */
    if (f(game, 4 /* ProcessPowerThrottling */, &t, sizeof(t))) { InterlockedExchange(&g_ecoff, 2); return; }
    t.mask = 0x1;                                                         /* Windows 10: IGNORE_TIMER_RESOLUTION yo'q */
    if (f(game, 4, &t, sizeof(t))) InterlockedExchange(&g_ecoff, 1);
}
static void timer_off(void)
{
    if (g_tper) timeEndPeriod(1);
    g_tper = FALSE;
}

/* ---------------- 4) ikki videokartali noutbuk ----------------
 * Ko'p noutbukda kuchsiz ichki (Intel/AMD) va kuchli (NVIDIA/AMD) videokarta bor; Windows CS 1.6 ni ko'pincha ichkisida ochadi -
 * FPS 2-3 barobar past. Windows 10 1803+ "Параметры > Дисплей > Графика" dagi rasmiy tanlov: HKCU\...\DirectX\UserGpuPreferences,
 * qiymat nomi - o'yin exe yo'li, "GpuPreference=2;" - yuqori unumdorlik. O'yinchi o'zi tanlagan bo'lsa (biz yozmagan qiymat) - tegmaymiz */
static volatile LONG g_gpup = 0;                 /* 0 bitta videokarta / aniqlanmadi, 1 hozir tanlandi, 2 avval biz tanlaganmiz, 3 o'yinchi o'zi tanlagan */
static char g_gpun[160] = "";                    /* kuchli videokarta nomi (hisobot uchun) */
static void gpu_prefer(const wchar_t *exe)
{
    InterlockedExchange(&g_gpup, 0); g_gpun[0] = 0;
    if (!o_tune || !exe || !exe[0] || ini_int(L"gpup_off")) return;
    HMODULE dx = LoadLibraryW(L"dxgi.dll"); if (!dx) return;
    t_CreateDXGIFactory1 cf = (t_CreateDXGIFactory1)GetProcAddress(dx, "CreateDXGIFactory1");
    IDXGIFactory1 *fac = NULL; IDXGIAdapter1 *ad = NULL; int ig = 0, dg = 0;
    if (!cf || FAILED(cf(&IID_IDXGIFactory1, (void **)&fac))) return;
    for (UINT a = 0; a < 8 && IDXGIFactory1_EnumAdapters1(fac, a, &ad) != DXGI_ERROR_NOT_FOUND; a++) {
        DXGI_ADAPTER_DESC1 d;
        if (SUCCEEDED(IDXGIAdapter1_GetDesc1(ad, &d)) && !(d.Flags & 2 /* SOFTWARE */) && d.VendorId != 0x1414 /* Microsoft Basic */) {
            BOOL disc = d.VendorId == 0x10DE || ((d.VendorId == 0x1002 || d.VendorId == 0x8086) && d.DedicatedVideoMemory >= ((SIZE_T)2 << 30));
            if (disc) { dg++; if (!g_gpun[0]) WideCharToMultiByte(CP_UTF8, 0, d.Description, -1, g_gpun, sizeof(g_gpun), NULL, NULL); } else ig++;
        }
        IDXGIAdapter1_Release(ad); ad = NULL;
    }
    IDXGIFactory1_Release(fac);
    if (!dg || !ig) { g_gpun[0] = 0; return; }   /* bitta videokarta (kompyuter, oddiy noutbuk) - tanlash kerak emas */
    HKEY k; wchar_t cur[64]; DWORD t = 0, sz = sizeof(cur);
    if (RegCreateKeyExW(HKEY_CURRENT_USER, L"Software\\Microsoft\\DirectX\\UserGpuPreferences", 0, NULL, 0, KEY_QUERY_VALUE | KEY_SET_VALUE, NULL, &k, NULL) != ERROR_SUCCESS) return;
    if (RegQueryValueExW(k, exe, NULL, &t, (BYTE *)cur, &sz) == ERROR_SUCCESS) {
        InterlockedExchange(&g_gpup, ini_int(L"gpup") ? 2 : 3);           /* qiymat bor: biz yozganmiz yoki o'yinchi o'zi tanlagan */
    } else {
        static const wchar_t v[] = L"GpuPreference=2;";
        if (RegSetValueExW(k, exe, 0, REG_SZ, (const BYTE *)v, sizeof(v)) == ERROR_SUCCESS) { ini_set_int(L"gpup", 1); InterlockedExchange(&g_gpup, 1); }
    }
    RegCloseKey(k);
}

/* ---------------- 3) lag aniqlagich ---------------- */
#define NM_N 30
typedef struct { short v[NM_N]; int n, pos; } NmSer;                     /* v: ms, -1 - javob kelmadi */
static void nm_add(NmSer *s, int ms) { s->v[s->pos] = (short)(ms < 0 ? -1 : ms > 5000 ? 5000 : ms); s->pos = (s->pos + 1) % NM_N; if (s->n < NM_N) s->n++; }
/* o'rtacha, sakrash (ketma-ket farqlar o'rtachasi), eng katta, yo'qotish %. Hech javob bo'lmasa (ICMP yopiq) - -1 */
static int nm_stat(const NmSer *s, int *jit, int *mx, int *loss)
{
    int sum = 0, ok = 0, lost = 0, prev = -1, js = 0, jn = 0; *jit = 0; *mx = 0; *loss = 0;
    for (int i = 0; i < s->n; i++) {
        int v = s->v[(s->pos - s->n + i + NM_N) % NM_N];
        if (v < 0) { lost++; continue; }
        ok++; sum += v; if (v > *mx) *mx = v;
        if (prev >= 0) { js += abs(v - prev); jn++; } prev = v;
    }
    if (!ok) return -1;
    *jit = jn ? js / jn : 0; *loss = (lost * 100) / (ok + lost);
    return sum / ok;
}
static CRITICAL_SECTION g_nm_cs; static LONG g_nm_csi = 0;
static char g_nm_srv[80] = "";                                           /* "IP:port" yoki "host:port"; bo'sh - serverda emas */
static volatile LONG g_nm_seq = 0, g_nm_stop = 0;
static HANDLE g_nm_th = NULL;
static LONG g_nm_cnt[7] = { 0 };                                         /* sessiya: har xulosa necha marta (admin hisobot) */
static void nm_cs(void) { if (!InterlockedExchange(&g_nm_csi, 1)) InitializeCriticalSection(&g_nm_cs); }
static void net_set_server(const char *a)
{
    nm_cs();
    EnterCriticalSection(&g_nm_cs);
    if (a && strcmp(a, "-") && strlen(a) < sizeof(g_nm_srv) && strspn(a, "abcdefghijklmnopqrstuvwxyz0123456789.-:") == strlen(a) && strchr(a, ':')) lstrcpynA(g_nm_srv, a, sizeof(g_nm_srv));
    else g_nm_srv[0] = 0;
    LeaveCriticalSection(&g_nm_cs);
    InterlockedIncrement(&g_nm_seq);
}
static int nm_icmp(HANDLE h, IPAddr ip)
{
    char data[16] = "xclient-ping", rep[sizeof(ICMP_ECHO_REPLY) + 64];
    DWORD t0 = GetTickCount();
    if (!IcmpSendEcho(h, ip, data, sizeof(data), NULL, rep, sizeof(rep), 1000)) return -1;
    ICMP_ECHO_REPLY *r = (ICMP_ECHO_REPLY *)rep;
    if (r->Status != 0) return -1;
    (void)t0; return (int)r->RoundTripTime;
}
/* serverga bitta A2S_INFO: birinchi javob (ma'lumot yoki "challenge") kelguncha vaqt ~ ping */
static int nm_a2s(SOCKET s, const struct sockaddr_in *a)
{
    static const char q[] = "\xFF\xFF\xFF\xFFTSource Engine Query";
    char b[1400]; DWORD t0 = GetTickCount();
    for (;;) {                                                            /* eski javoblarni tashlab yuboramiz */
        fd_set fs; FD_ZERO(&fs); FD_SET(s, &fs); struct timeval tv = { 0, 0 };
        if (select(0, &fs, NULL, NULL, &tv) <= 0) break;
        if (recv(s, b, sizeof(b), 0) <= 0) break;
    }
    if (sendto(s, q, sizeof(q), 0, (const struct sockaddr *)a, sizeof(*a)) <= 0) return -1;
    while (GetTickCount() - t0 < 1000) {
        fd_set fs; FD_ZERO(&fs); FD_SET(s, &fs); struct timeval tv = { 0, 100000 };
        if (select(0, &fs, NULL, NULL, &tv) <= 0) continue;
        struct sockaddr_in f; int fl = sizeof(f);
        int n = recvfrom(s, b, sizeof(b), 0, (struct sockaddr *)&f, &fl);
        if (n >= 5 && *(int *)b == -1 && f.sin_addr.s_addr == a->sin_addr.s_addr) return (int)(GetTickCount() - t0);
    }
    return -1;
}
/* tarmoq kartalari orqali jami kelgan/ketgan baytlar (o'yinning o'zi ~10-30 KB/s) */
static BOOL nm_bytes(ULONGLONG *in, ULONGLONG *out)
{
    ULONG sz = 0; *in = *out = 0;
    if (GetIfTable(NULL, &sz, FALSE) != ERROR_INSUFFICIENT_BUFFER || !sz || sz > 4 * 1024 * 1024) return FALSE;
    MIB_IFTABLE *t = (MIB_IFTABLE *)malloc(sz); if (!t) return FALSE;
    BOOL ok = GetIfTable(t, &sz, FALSE) == NO_ERROR;
    if (ok) for (DWORD i = 0; i < t->dwNumEntries; i++) {
        MIB_IFROW *r = &t->table[i];
        if (r->dwType == 24 /* loopback */ || r->dwOperStatus < 4 /* ulangan emas */) continue;
        *in += r->dwInOctets; *out += r->dwOutOctets;
    }
    free(t);
    return ok;
}
/* internetni ko'p ishlatadigan dasturlar (faqat nomi tekshiriladi - hech narsa yopilmaydi) */
static void nm_hogs(char *out, int cap)
{
    static const char *nm[] = { "qbittorrent", "utorrent", "bittorrent", "biglybt", "transmission", "tixati", "deluge", "vuze", "mediaget", "torrent",
        "steam", "epicgameslauncher", "battle.net", "eadesktop", "origin", "onedrive", "dropbox", "googledrivefs", "yandexdisk", "megasync",
        "mousocoreworker", "wuauclt", "tiworker", "chrome", "msedge", "firefox", "opera", "browser", "yandex", NULL };
    static const char *lbl[] = { "torrent", "torrent", "torrent", "torrent", "torrent", "torrent", "torrent", "torrent", "torrent", "torrent",
        "steam", "epic", "battlenet", "ea", "ea", "onedrive", "dropbox", "gdrive", "ydisk", "mega",
        "winupdate", "winupdate", "winupdate", "browser", "browser", "browser", "browser", "browser", "browser", NULL };
    BOOL seen[32] = { 0 }; out[0] = 0;
    HANDLE sn = CreateToolhelp32Snapshot(TH32CS_SNAPPROCESS, 0); if (sn == INVALID_HANDLE_VALUE) return;
    PROCESSENTRY32W pe; pe.dwSize = sizeof(pe);
    for (BOOL ok = Process32FirstW(sn, &pe); ok; ok = Process32NextW(sn, &pe)) {
        char a[MAX_PATH]; WideCharToMultiByte(CP_ACP, 0, pe.szExeFile, -1, a, sizeof(a), NULL, NULL); a[MAX_PATH - 1] = 0;
        for (char *c = a; *c; c++) *c = (char)tolower((unsigned char)*c);
        for (int i = 0; nm[i]; i++) if (!strncmp(a, nm[i], strlen(nm[i]))) seen[i] = TRUE;
    }
    CloseHandle(sn);
    for (int i = 0; nm[i]; i++) {
        if (!seen[i] || strstr(out, lbl[i])) continue;
        if ((int)(strlen(out) + strlen(lbl[i]) + 2) >= cap) break;
        if (out[0]) strcat(out, ",");
        strcat(out, lbl[i]);
    }
}
static void nm_send(const char *s)
{
    char url[600]; _snprintf(url, sizeof(url), XC_SITE "xc_api.php?a=nmon&d=%s&s=%s", g_id, s); url[sizeof(url) - 1] = 0;
    free(http_get(url, NULL));
}
/* xulosa: 0 lag yo'q, 1 Wi-Fi/router, 2 internet (provayder), 3 server, 4 internetni boshqa dastur band qilgan, 5 hali o'lchanmoqda,
 * 6 server bilan lag bor, lekin router/internet ICMP ga javob bermaydi - sababi aniq emas */
static const char *NM_V[] = { "ok", "lan", "isp", "srv", "band", "wait", "lag" };
static DWORD WINAPI nm_thread(LPVOID game)
{
    WSADATA wd; NmSer gw = { { 0 }, 0, 0 }, in = { { 0 }, 0, 0 }, sv = { { 0 }, 0, 0 };
    if (WSAStartup(MAKEWORD(2, 2), &wd) != 0) { CloseHandle((HANDLE)game); return 0; }
    HANDLE ih = IcmpCreateFile();
    SOCKET us = socket(AF_INET, SOCK_DGRAM, IPPROTO_UDP); if (us != INVALID_SOCKET) rl_noreset(us);
    IPAddr gwip = 0, inip = inet_addr("1.1.1.1");
    struct sockaddr_in sa; ZeroMemory(&sa, sizeof(sa)); sa.sin_family = AF_INET;
    LONG seq = -1; int it = 0, lastv = -1, bandKB = 0, upKB = 0; DWORD tSent = 0, tB = 0; ULONGLONG bi0 = 0, bo0 = 0; BOOL haveB = FALSE;
    char srv[80] = "", hogs[120] = "", line[400];
    while (!g_nm_stop && WaitForSingleObject((HANDLE)game, 0) == WAIT_TIMEOUT) {
        DWORD t0 = GetTickCount();
        if (seq != g_nm_seq) {                                            /* menyu boshqa serverga ulandi / chiqdi */
            seq = g_nm_seq;
            nm_cs(); EnterCriticalSection(&g_nm_cs); lstrcpynA(srv, g_nm_srv, sizeof(srv)); LeaveCriticalSection(&g_nm_cs);
            sv.n = sv.pos = 0; sa.sin_addr.s_addr = 0; lastv = -1;
            if (srv[0]) {
                char host[80]; lstrcpynA(host, srv, sizeof(host)); char *c = strrchr(host, ':'); int port = c ? atoi(c + 1) : 27015; if (c) *c = 0;
                unsigned long ip = inet_addr(host);
                if (ip == INADDR_NONE) { struct hostent *he = gethostbyname(host); if (he && he->h_addrtype == AF_INET && he->h_addr_list[0]) memcpy(&ip, he->h_addr_list[0], 4); }
                if (ip != INADDR_NONE && port > 0 && port < 65536) { sa.sin_addr.s_addr = ip; sa.sin_port = htons((u_short)port); }
            }
        }
        if (!srv[0] || !sa.sin_addr.s_addr) { WaitForSingleObject((HANDLE)game, 2000); continue; }   /* menyuda / serverda emas - o'lchamaymiz */
        if (!gwip || it % 30 == 0) {                                      /* router (shlyuz): internetga boradigan yo'lning birinchi qadami */
            MIB_IPFORWARDROW r; if (GetBestRoute(inip, 0, &r) == NO_ERROR && r.dwForwardNextHop) gwip = r.dwForwardNextHop;
        }
        if (ih != INVALID_HANDLE_VALUE) {
            if (gwip) nm_add(&gw, nm_icmp(ih, gwip));
            nm_add(&in, nm_icmp(ih, inip));
        }
        if (sa.sin_addr.s_addr && us != INVALID_SOCKET && it % 2 == 0) nm_add(&sv, nm_a2s(us, &sa));
        { ULONGLONG bi, bo; DWORD tn = GetTickCount();
          if (nm_bytes(&bi, &bo)) { if (haveB && tn > tB && bi >= bi0 && bo >= bo0) { bandKB = (int)((bi - bi0) / (tn - tB)); upKB = (int)((bo - bo0) / (tn - tB)); }   /* bayt/ms = KB/s */
                                    bi0 = bi; bo0 = bo; tB = tn; haveB = TRUE; } }
        it++;
        {
            int gj, gm, gl, ij, im, il, sj, smx, sl;
            int ga = nm_stat(&gw, &gj, &gm, &gl), ia = nm_stat(&in, &ij, &im, &il), sp = nm_stat(&sv, &sj, &smx, &sl);
            BOOL gbad = ga >= 0 && gw.n >= 8 && (gl >= 5 || gj >= 15 || ga >= 30);           /* uy tarmog'i (Wi-Fi/router) odatda 1-5 ms */
            BOOL ibad = ia >= 0 && in.n >= 8 && (il >= 5 || ij >= 25);
            BOOL sbad = sp >= 0 && sv.n >= 5 && (sl >= 10 || sj >= 30 || sp >= 150);
            BOOL band = bandKB >= 300 || upKB >= 120;                     /* o'yindan tashqari narsa yuklayapti/yuboryapti */
            int v = sv.n < 5 && in.n < 8 ? 5 : gbad ? 1 : (ibad || (sbad && ia >= 150)) ? 2 : sbad ? (ia >= 0 ? 3 : 6) : 0;
            if (v != 0 && v != 5 && band) v = 4;                          /* lag bor va internet band - avvalo shuni yopish kerak */
            if (band && (v != lastv || it % 15 == 0 || !hogs[0])) nm_hogs(hogs, sizeof(hogs));   /* jarayonlar ro'yxati - faqat internet band bo'lsa, 30 s da bir */
            if (v != 5) InterlockedIncrement(&g_nm_cnt[v]);
            DWORD tn = GetTickCount();
            if (lastv < 0 || (v != lastv && tn - tSent > 20000) || tn - tSent > 30000) {   /* saytga ko'pi bilan 20 s da bir (holat tez-tez almashsa ham) */
                _snprintf(line, sizeof(line), "v=%s;gp=%d;gj=%d;gl=%d;ip=%d;ij=%d;il=%d;sp=%d;sj=%d;sl=%d;sm=%d;dn=%d;up=%d;w=%ld;wf=%ld;h=%s",
                    NM_V[v], ga, gj, gl, ia, ij, il, sp, sj, sl, smx, bandKB, upKB, (long)g_wifi, (long)g_wifi_fix, band ? hogs : "");
                line[sizeof(line) - 1] = 0;
                for (char *c = line; *c; c++) if (*c == ' ') *c = '_';
                nm_send(line); lastv = v; tSent = tn;
            }
        }
        DWORD el = GetTickCount() - t0;
        if (el < 2000) WaitForSingleObject((HANDLE)game, 2000 - el);
    }
    if (us != INVALID_SOCKET) closesocket(us);
    if (ih != INVALID_HANDLE_VALUE) IcmpCloseHandle(ih);
    WSACleanup();
    CloseHandle((HANDLE)game);
    return 0;
}

static void net_begin(HANDLE game)
{
    InterlockedExchange(&g_wifi, 0); InterlockedExchange(&g_wifi_fix, 0); InterlockedExchange(&g_ecoff, 0); g_tper_was = FALSE;
    for (int i = 0; i < 7; i++) g_nm_cnt[i] = 0;
    net_set_server("-");
    wifi_on();
    timer_on(game);
    if (ini_int(L"nm_off")) return;
    HANDLE dup = NULL;
    if (!DuplicateHandle(GetCurrentProcess(), game, GetCurrentProcess(), &dup, SYNCHRONIZE, FALSE, 0)) return;
    InterlockedExchange(&g_nm_stop, 0);
    g_nm_th = CreateThread(NULL, 0, nm_thread, dup, 0, NULL);
    if (!g_nm_th) CloseHandle(dup);
}
static void net_end(void)
{
    InterlockedExchange(&g_nm_stop, 1);
    if (g_nm_th) { WaitForSingleObject(g_nm_th, 5000); CloseHandle(g_nm_th); g_nm_th = NULL; }
    wifi_off();
    timer_off();
    LONG tot = 0; for (int i = 0; i < 7; i++) if (i != 5) tot += g_nm_cnt[i];
    if ((tot >= 30 || g_wifi_fix || g_gpup == 1) && !g_probx[0]) {                       /* admin > Muammolar: lag qayerda bo'lgani (o'lchovlar soni) */
        char raw[400]; _snprintf(raw, sizeof(raw), "ok=%ld lan=%ld isp=%ld srv=%ld band=%ld lag=%ld wifi=%ld wfix=%ld eco=%ld tper=%d gpup=%ld gpu=%.60s", (long)g_nm_cnt[0], (long)g_nm_cnt[1], (long)g_nm_cnt[2],
            (long)g_nm_cnt[3], (long)g_nm_cnt[4], (long)g_nm_cnt[6], (long)g_wifi, (long)g_wifi_fix, (long)g_ecoff, (int)(g_tper_was ? 1 : 0), (long)g_gpup, g_gpun); raw[399] = 0;
        url_escape(g_probx, sizeof(g_probx), raw); prob_send("netmon", 0); g_probx[0] = 0;
    }
}
