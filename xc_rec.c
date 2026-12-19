/* =====================================================================
 *  X CLIENT — o'yinni MP4 qilib yozish (xclient_launcher.c ichiga #include qilinadi)
 *  O'yin ochiq turganda F10: yozishni boshlash / to'xtatish. Hech qanday qo'shimcha dastur kerak emas:
 *    tasvir - Desktop Duplication (DXGI 1.2, Windows 8+), ovoz - WASAPI loopback (o'yinda eshitilayotgan ovoz),
 *    siqish - Media Foundation (H.264 + AAC, .mp4). DLL lar dinamik yuklanadi: Windows N (Media Feature Pack siz)
 *    yoki Windows 7 da launcher baribir ochiladi, faqat yozish ishlamaydi (xato ovozi).
 *  Videolar: Videolar\X CLIENT\xc_YYYYMMDD_HHMMSS.mp4. O'yin yopilgach papka ochiladi.
 * ===================================================================== */
#define COBJMACROS
#include <winsock2.h>
#include <iphlpapi.h>
#ifdef _MSC_VER
#pragma comment(lib, "ws2_32.lib")
#pragma comment(lib, "iphlpapi.lib")
#endif
#include <d3d11.h>
#include <d3d10.h>
#include <dxgi1_2.h>
#include <mfapi.h>
#include <mfidl.h>
#include <mfreadwrite.h>
#include <mferror.h>
#include <mmdeviceapi.h>
#include <audioclient.h>
#include <strmif.h>
#ifdef _MSC_VER
#pragma comment(lib, "dxguid.lib")
#pragma comment(lib, "mfuuid.lib")
#endif

#define REC_FPS      30             /* protsessor bilan siqilganda */
#define REC_FPS_GPU  60             /* videokarta bilan siqilganda - silliq va FPS ga ta'sir qilmaydi */
#define REC_MAX_W    1920
#define REC_MAX_H    1080
#define REC_MAX_SEC  (60 * 60)          /* bir video eng ko'pi 1 soat - disk to'lib qolmasin */
#define REC_HOTKEY   VK_F10

static const GUID XC_CLSID_MMDevEnum   = { 0xBCDE0395, 0xE52F, 0x467C, { 0x8E, 0x3D, 0xC4, 0x57, 0x92, 0x91, 0x69, 0x2E } };
static const GUID XC_IID_IMMDevEnum    = { 0xA95664D2, 0x9614, 0x4F35, { 0xA7, 0x46, 0xDE, 0x8D, 0xB6, 0x36, 0x17, 0xE6 } };
static const GUID XC_IID_IAudioClient  = { 0x1CB9AD4C, 0xDBFA, 0x4C32, { 0xB1, 0x78, 0xC2, 0xF5, 0x68, 0xA7, 0x03, 0xB2 } };
static const GUID XC_IID_IAudioCapture = { 0xC8ADBD64, 0xE71E, 0x48A0, { 0xA4, 0xDE, 0x18, 0x5C, 0x39, 0x5C, 0xD3, 0x17 } };
/* siqgich sozlamalari (codecapi.h): o'zgaruvchan bitreyt - jim sahnada kam joy, harakatda ko'proq */
static const GUID XC_IID_ICodecAPI     = { 0x901DB4C7, 0x31CE, 0x41A2, { 0x85, 0xDC, 0x8F, 0xA0, 0xBF, 0x41, 0xB8, 0xDA } };
static const GUID XC_CAPI_RateControl  = { 0x1C0608E9, 0x370C, 0x4710, { 0x8A, 0x58, 0xCB, 0x61, 0x81, 0xC4, 0x24, 0x23 } };
static const GUID XC_CAPI_MeanBitRate  = { 0xF7222374, 0x2144, 0x4815, { 0xB5, 0x50, 0xA3, 0x7F, 0x8E, 0x12, 0xEE, 0x52 } };
static const GUID XC_CAPI_GOPSize      = { 0x95F31B26, 0x95A4, 0x41AA, { 0x93, 0x03, 0x24, 0x6A, 0x7F, 0xC6, 0xEE, 0xF1 } };
static const GUID XC_CAPI_BFrames      = { 0x8D390AAC, 0xDC5C, 0x4200, { 0xB5, 0x7F, 0x81, 0x4D, 0x04, 0xBA, 0xBA, 0xB2 } };
static const GUID XC_SUBTYPE_FLOAT     = { 0x00000003, 0x0000, 0x0010, { 0x80, 0x00, 0x00, 0xAA, 0x00, 0x38, 0x9B, 0x71 } };

typedef HRESULT (WINAPI *t_D3D11CreateDevice)(IDXGIAdapter *, D3D_DRIVER_TYPE, HMODULE, UINT, const D3D_FEATURE_LEVEL *, UINT, UINT,
                                              ID3D11Device **, D3D_FEATURE_LEVEL *, ID3D11DeviceContext **);
typedef HRESULT (WINAPI *t_CreateDXGIFactory1)(REFIID, void **);
typedef HRESULT (WINAPI *t_MFStartup)(ULONG, DWORD);
typedef HRESULT (WINAPI *t_MFShutdown)(void);
typedef HRESULT (WINAPI *t_MFCreateMediaType)(IMFMediaType **);
typedef HRESULT (WINAPI *t_MFCreateSample)(IMFSample **);
typedef HRESULT (WINAPI *t_MFCreateMemoryBuffer)(DWORD, IMFMediaBuffer **);
typedef HRESULT (WINAPI *t_MFCreateAttributes)(IMFAttributes **, UINT32);
typedef HRESULT (WINAPI *t_MFCreateSinkWriterFromURL)(LPCWSTR, IMFByteStream *, IMFAttributes *, IMFSinkWriter **);
typedef HRESULT (WINAPI *t_MFCreateSourceReaderFromURL)(LPCWSTR, IMFAttributes *, IMFSourceReader **);
typedef HRESULT (WINAPI *t_MFCreateDXGIDeviceManager)(UINT *, IMFDXGIDeviceManager **);
typedef HRESULT (WINAPI *t_MFCreateDXGISurfaceBuffer)(REFIID, IUnknown *, UINT, BOOL, IMFMediaBuffer **);

static struct {
    t_D3D11CreateDevice D3D11CreateDevice; t_CreateDXGIFactory1 CreateDXGIFactory1;
    t_MFStartup MFStartup; t_MFShutdown MFShutdown; t_MFCreateMediaType MFCreateMediaType; t_MFCreateSample MFCreateSample;
    t_MFCreateMemoryBuffer MFCreateMemoryBuffer; t_MFCreateAttributes MFCreateAttributes; t_MFCreateSinkWriterFromURL MFCreateSinkWriterFromURL;
    t_MFCreateSourceReaderFromURL MFCreateSourceReaderFromURL;
    t_MFCreateDXGIDeviceManager MFCreateDXGIDeviceManager; t_MFCreateDXGISurfaceBuffer MFCreateDXGISurfaceBuffer;   /* Windows 8+; bo'lmasa - protsessor yo'li */
} rf;

static BOOL rec_load(void)
{
    static int st = 0;                  /* 0 - hali yuklanmagan, 1 - bor, -1 - yo'q */
    if (st) return st > 0;
    HMODULE d3d = LoadLibraryW(L"d3d11.dll"), dxgi = LoadLibraryW(L"dxgi.dll"), mfp = LoadLibraryW(L"mfplat.dll"), mfrw = LoadLibraryW(L"mfreadwrite.dll");
    st = -1;
    if (!d3d || !dxgi || !mfp || !mfrw) return FALSE;
    rf.D3D11CreateDevice = (t_D3D11CreateDevice)GetProcAddress(d3d, "D3D11CreateDevice");
    rf.CreateDXGIFactory1 = (t_CreateDXGIFactory1)GetProcAddress(dxgi, "CreateDXGIFactory1");
    rf.MFStartup = (t_MFStartup)GetProcAddress(mfp, "MFStartup");
    rf.MFShutdown = (t_MFShutdown)GetProcAddress(mfp, "MFShutdown");
    rf.MFCreateMediaType = (t_MFCreateMediaType)GetProcAddress(mfp, "MFCreateMediaType");
    rf.MFCreateSample = (t_MFCreateSample)GetProcAddress(mfp, "MFCreateSample");
    rf.MFCreateMemoryBuffer = (t_MFCreateMemoryBuffer)GetProcAddress(mfp, "MFCreateMemoryBuffer");
    rf.MFCreateAttributes = (t_MFCreateAttributes)GetProcAddress(mfp, "MFCreateAttributes");
    rf.MFCreateSinkWriterFromURL = (t_MFCreateSinkWriterFromURL)GetProcAddress(mfrw, "MFCreateSinkWriterFromURL");
    rf.MFCreateSourceReaderFromURL = (t_MFCreateSourceReaderFromURL)GetProcAddress(mfrw, "MFCreateSourceReaderFromURL");
    rf.MFCreateDXGIDeviceManager = (t_MFCreateDXGIDeviceManager)GetProcAddress(mfp, "MFCreateDXGIDeviceManager");
    rf.MFCreateDXGISurfaceBuffer = (t_MFCreateDXGISurfaceBuffer)GetProcAddress(mfp, "MFCreateDXGISurfaceBuffer");
    if (!rf.D3D11CreateDevice || !rf.CreateDXGIFactory1 || !rf.MFStartup || !rf.MFShutdown || !rf.MFCreateMediaType || !rf.MFCreateSample
        || !rf.MFCreateMemoryBuffer || !rf.MFCreateAttributes || !rf.MFCreateSinkWriterFromURL) return FALSE;
    st = 1;
    return TRUE;
}

#define SREL(p) do { if (p) { (p)->lpVtbl->Release(p); (p) = NULL; } } while (0)

/* sifat (menyu > Demo > Video sifati): 2 - yuqori (videokarta, 60 kadr, asl o'lcham), 1 - o'rtacha (videokarta, 30 kadr),
 * 0 - kichik (720p, 30 kadr, kam bitreyt - Telegramga yuborish uchun) */
static int g_buf_fail = 0;                    /* bufer necha marta ochilmadi (4 dan keyin - bu kompyuterda F9 yo'q) */
static int g_vq = 1, g_mic = 0, g_rb = 1, g_vfmt = 0, g_cap_full = 0;   /* g_vfmt: 0 asl, 1 oddiy 4:3, 2 keng 16:9, 3 tik 9:16, 4 kvadrat 1:1 (menyu > Demo > Video formati) */   /* g_mic - mikrofon ovozi videoda; g_rb - "oxirgi 30 soniya" (F9) */
static void rec_quality(void)
{
    char url[200];
    _snprintf(url, sizeof(url), XC_SITE "xc_api.php?a=vq&d=%s", g_id); url[sizeof(url) - 1] = 0;
    char *r = http_get(url, NULL);
    if (r) {
        g_vq = !strncmp(r, "hi", 2) ? 2 : !strncmp(r, "low", 3) ? 0 : !strncmp(r, "auto", 4) ? (pc_weak() ? 0 : 1) : 1;   /* auto: kuchsiz kompyuterda 720p 30 kadr - yozish paytida FPS tushmasin */
        char q[8]; int mic = 0, rb = 1, rsk = -1, vf = 0;
        /* rb: 0/1 - o'yinchi o'zi tanlagan, 2 - tanlamagan (avto: oddiy kompyuterda o'chiq) */
        int nf = sscanf(r, "%7s %d %d %d %d", q, &mic, &rb, &rsk, &vf);
        if (nf >= 2) { g_mic = mic ? 1 : 0; g_rb = rb == 2 ? !pc_weak() : rb ? 1 : 0; }
        g_vfmt = nf >= 5 && vf >= 0 && vf <= 4 ? vf : 0;
        if (rsk >= 0 && rsk <= 6 && rsk != o_rsk) { o_rsk = rsk; ini_set_int(L"rsk", rsk + 1); radar_skin(rsk); }   /* menyuda radar foni almashdi - keyingi xaritadan ko'rinadi */
        free(r);
    }   /* internet bo'lmasa - oldingi tanlov */
}
static volatile LONG g_rec_run = 0;     /* 1 - yozilyapti; 0 ga tushsa yozuv oqimi faylni yopadi */
static HANDLE g_rec_th = NULL;
static HWND g_rec_wnd = NULL;
static wchar_t g_rec_last[MAX_PATH] = L"";
static int g_rec_saved = 0;

/* Videolar\X CLIENT papkasi - yoki o'yinchi menyuda tanlagan papka (xclient.ini [x] vdir; papka yo'qolsa - standart) */
static BOOL vid_dir(wchar_t *out)
{
    wchar_t ini[MAX_PATH], c[MAX_PATH] = L""; ini_path(ini);
    GetPrivateProfileStringW(L"x", L"vdir", L"", c, MAX_PATH, ini);
    if (c[0] && wcslen(c) < MAX_PATH - 40) {
        DWORD at = GetFileAttributesW(c);
        if (at != INVALID_FILE_ATTRIBUTES && (at & FILE_ATTRIBUTE_DIRECTORY)) { lstrcpynW(out, c, MAX_PATH); return TRUE; }
    }
    if (FAILED(SHGetFolderPathW(NULL, CSIDL_MYVIDEO | CSIDL_FLAG_CREATE, NULL, 0, out))) return FALSE;
    wcscat(out, L"\\X CLIENT");
    CreateDirectoryW(out, NULL);
    return TRUE;
}
/* "&vl=xc_20261025_143012~85,..." - eng yangi 120 ta video (nom~MB) */
typedef struct { char n[20]; ULONGLONG t; unsigned mb; } VidF;
static int vid_cmp(const void *a, const void *b) { ULONGLONG x = ((const VidF *)a)->t, y = ((const VidF *)b)->t; return x < y ? 1 : x > y ? -1 : 0; }
static BOOL vid_name_ok(const char *n);
static void vid_list(char *out, size_t cap)
{
    wchar_t dir[MAX_PATH], pat[MAX_PATH];
    out[0] = 0;
    if (!vid_dir(dir)) { lstrcpynA(out, "&vl=", (int)cap); return; }
    {   /* "&vd=<hex utf8>" - MP4 saqlanadigan papka (menyu Demo bo'limida ko'rsatiladi) */
        char u8[MAX_PATH * 3]; int n8 = WideCharToMultiByte(CP_UTF8, 0, dir, -1, u8, sizeof(u8), NULL, NULL);
        if (n8 > 1 && (size_t)(n8 - 1) * 2 + 40 < cap / 3) {
            size_t q = (size_t)_snprintf(out, cap, "&vd=");
            for (int i = 0; i < n8 - 1; i++) q += (size_t)_snprintf(out + q, cap - q, "%02x", (unsigned char)u8[i]);
        }
    }
    { size_t q = strlen(out); lstrcpynA(out + q, "&vl=", (int)(cap - q)); }
    _snwprintf(pat, MAX_PATH, L"%s\\xc_*.mp4", dir); pat[MAX_PATH - 1] = 0;
    VidF *l = (VidF *)malloc(sizeof(VidF) * 1000); int n = 0;
    if (!l) return;
    WIN32_FIND_DATAW fd;
    HANDLE h = FindFirstFileW(pat, &fd);
    if (h != INVALID_HANDLE_VALUE) {
        do {
            if ((fd.dwFileAttributes & FILE_ATTRIBUTE_DIRECTORY) || wcslen(fd.cFileName) != 22 || n >= 1000) continue;
            WideCharToMultiByte(CP_UTF8, 0, fd.cFileName, 18, l[n].n, 19, NULL, NULL); l[n].n[18] = 0;
            if (!vid_name_ok(l[n].n)) continue;
            l[n].t = ((ULONGLONG)fd.ftLastWriteTime.dwHighDateTime << 32) | fd.ftLastWriteTime.dwLowDateTime;
            l[n].mb = (unsigned)(((((ULONGLONG)fd.nFileSizeHigh << 32) | fd.nFileSizeLow) + 524288) / 1048576);
            n++;
        } while (FindNextFileW(h, &fd));
        FindClose(h);
    }
    qsort(l, n, sizeof(VidF), vid_cmp);
    size_t len = strlen(out);
    for (int i = 0; i < n && i < 120; i++) {
        if (len + 32 >= cap) break;
        len += _snprintf(out + len, cap - len, "%s%s~%u", i ? "," : "", l[i].n, l[i].mb);
    }
    out[cap - 1] = 0;
    free(l);
}
static BOOL vid_name_ok(const char *n)     /* xc_YYYYMMDD_HHMMSS */
{
    if (strlen(n) != 18 || strncmp(n, "xc_", 3) || n[11] != '_') return FALSE;
    for (int i = 3; i < 18; i++) if (i != 11 && (n[i] < '0' || n[i] > '9')) return FALSE;
    return TRUE;
}

/* ---- tasvir: o'yin turgan monitorni Desktop Duplication bilan olish ---- */
typedef struct {
    ID3D11Device *dev; ID3D11DeviceContext *ctx; IDXGIOutputDuplication *dup; IDXGIOutput1 *out1;
    ID3D11Texture2D *stg[2]; int si, sfull[2];  /* protsessor yo'li: ikki navbatli nusxa - videokartani kutib qolmaslik uchun */
    BOOL gpu, sizechg; ID3D11Texture2D *gtex;   /* videokarta yo'li: oxirgi kadr videokarta xotirasida */
    UINT fps, sw, sh;                           /* manba (monitor) o'lchami */
    UINT tw, th; BYTE *frame;                   /* video o'lchami va oxirgi kadr (BGRA, tepadan pastga) */
    int *xmap, *ymap; UINT mw, mh;              /* manba -> video (kattalashtirish/kichraytirish) */
} Cap;

static void cap_maps(Cap *c, UINT sw, UINT sh)
{
    if (c->xmap && c->mw == sw && c->mh == sh) return;
    free(c->xmap); free(c->ymap);
    c->xmap = (int *)malloc(sizeof(int) * c->tw); c->ymap = (int *)malloc(sizeof(int) * c->th);
    if (!c->xmap || !c->ymap) { free(c->xmap); free(c->ymap); c->xmap = c->ymap = NULL; return; }
    for (UINT x = 0; x < c->tw; x++) c->xmap[x] = (int)((ULONGLONG)x * sw / c->tw) * 4;
    for (UINT y = 0; y < c->th; y++) c->ymap[y] = (int)((ULONGLONG)y * sh / c->th);
    c->mw = sw; c->mh = sh;
}

static BOOL cap_open(Cap *c, HWND game, BOOL gpu)
{
    IDXGIFactory1 *fac = NULL; IDXGIAdapter1 *ad = NULL, *best_ad = NULL; IDXGIOutput *out = NULL, *best = NULL;
    RECT wr; POINT pt = { 0, 0 };
    if (game && GetWindowRect(game, &wr)) { pt.x = (wr.left + wr.right) / 2; pt.y = (wr.top + wr.bottom) / 2; }
    if (FAILED(rf.CreateDXGIFactory1(&IID_IDXGIFactory1, (void **)&fac))) return FALSE;
    for (UINT a = 0; IDXGIFactory1_EnumAdapters1(fac, a, &ad) != DXGI_ERROR_NOT_FOUND; a++) {
        for (UINT o = 0; IDXGIAdapter1_EnumOutputs(ad, o, &out) != DXGI_ERROR_NOT_FOUND; o++) {
            DXGI_OUTPUT_DESC d;
            BOOL hit = SUCCEEDED(IDXGIOutput_GetDesc(out, &d)) && d.AttachedToDesktop && PtInRect(&d.DesktopCoordinates, pt);
            if (!best || hit) {         /* birinchi monitor - zaxira; o'yin oynasi turgani - asosiy */
                SREL(best); SREL(best_ad);
                best = out; best_ad = ad; IDXGIAdapter1_AddRef(ad); out = NULL;
                if (hit) break;
            }
            SREL(out);
        }
        SREL(ad);
        if (best && game) { DXGI_OUTPUT_DESC d; if (SUCCEEDED(IDXGIOutput_GetDesc(best, &d)) && PtInRect(&d.DesktopCoordinates, pt)) break; }
    }
    SREL(fac);
    if (!best) { SREL(best_ad); return FALSE; }
    UINT fl = D3D11_CREATE_DEVICE_BGRA_SUPPORT | (gpu ? D3D11_CREATE_DEVICE_VIDEO_SUPPORT : 0);
    HRESULT hr = rf.D3D11CreateDevice((IDXGIAdapter *)best_ad, D3D_DRIVER_TYPE_UNKNOWN, NULL, fl, NULL, 0, D3D11_SDK_VERSION, &c->dev, NULL, &c->ctx);
    if (SUCCEEDED(hr) && gpu) {            /* siqgich boshqa oqimda shu qurilmadan foydalanadi */
        ID3D10Multithread *mt = NULL;
        if (SUCCEEDED(ID3D11DeviceContext_QueryInterface(c->ctx, &IID_ID3D10Multithread, (void **)&mt))) { ID3D10Multithread_SetMultithreadProtected(mt, TRUE); SREL(mt); }
        else hr = E_FAIL;
    }
    SREL(best_ad);
    if (SUCCEEDED(hr)) hr = IDXGIOutput_QueryInterface(best, &IID_IDXGIOutput1, (void **)&c->out1);
    SREL(best);
    if (FAILED(hr)) return FALSE;
    if (FAILED(IDXGIOutput1_DuplicateOutput(c->out1, (IUnknown *)c->dev, &c->dup))) return FALSE;
    DXGI_OUTDUPL_DESC dd;
    IDXGIOutputDuplication_GetDesc(c->dup, &dd);
    c->sw = dd.ModeDesc.Width; c->sh = dd.ModeDesc.Height;
    if (c->sw < 64 || c->sh < 64) return FALSE;
    c->gpu = gpu; c->fps = gpu && g_vq == 2 ? REC_FPS_GPU : REC_FPS;
    if (gpu) {                              /* asl o'lchamda, kichraytirmasdan - eng tiniq */
        if ((c->sw | c->sh) & 1 || c->sw > 4096 || c->sh > 2304) return FALSE;
        c->tw = c->sw; c->th = c->sh;
        return TRUE;
    }
    double k = 1.0;
    UINT mw = g_cap_full ? 8192 : g_vq ? REC_MAX_W : 1280, mh = g_cap_full ? 8192 : g_vq ? REC_MAX_H : 720;   /* F11 skrinshot - asl o'lchamda */
    if (c->sw > mw || c->sh > mh) { double kx = (double)mw / c->sw, ky = (double)mh / c->sh; k = kx < ky ? kx : ky; }
    c->tw = ((UINT)(c->sw * k)) & ~1u; c->th = ((UINT)(c->sh * k)) & ~1u;
    c->frame = (BYTE *)calloc((size_t)c->tw * c->th, 4);
    return c->frame != NULL;
}

/* o'yin o'lchamni almashtirsa (to'liq ekran / oyna) duplication yo'qoladi - qayta ochamiz, video o'lchami o'zgarmaydi */
static void cap_reopen(Cap *c)
{
    SREL(c->dup);
    if (c->out1 && SUCCEEDED(IDXGIOutput1_DuplicateOutput(c->out1, (IUnknown *)c->dev, &c->dup))) {
        DXGI_OUTDUPL_DESC dd; IDXGIOutputDuplication_GetDesc(c->dup, &dd);
        c->sw = dd.ModeDesc.Width; c->sh = dd.ModeDesc.Height;
    }
}

static void cap_cpu_copy(Cap *c, ID3D11Texture2D *stg)
{
    D3D11_TEXTURE2D_DESC td; D3D11_MAPPED_SUBRESOURCE m;
    ID3D11Texture2D_GetDesc(stg, &td);
    if (FAILED(ID3D11DeviceContext_Map(c->ctx, (ID3D11Resource *)stg, 0, D3D11_MAP_READ, 0, &m))) return;
    const BYTE *src = (const BYTE *)m.pData;
    if (td.Width >= c->tw && td.Height >= c->th && td.Width - c->tw <= 1 && td.Height - c->th <= 1) {
        for (UINT y = 0; y < c->th; y++) memcpy(c->frame + (size_t)y * c->tw * 4, src + (size_t)y * m.RowPitch, (size_t)c->tw * 4);
    } else {
        cap_maps(c, td.Width, td.Height);
        if (c->xmap) for (UINT y = 0; y < c->th; y++) {
            const BYTE *row = src + (size_t)c->ymap[y] * m.RowPitch;
            DWORD *dst = (DWORD *)(c->frame + (size_t)y * c->tw * 4);
            for (UINT x = 0; x < c->tw; x++) dst[x] = *(const DWORD *)(row + c->xmap[x]);
        }
    }
    ID3D11DeviceContext_Unmap(c->ctx, (ID3D11Resource *)stg, 0);
}

static ID3D11Texture2D *tex_like(Cap *c, const D3D11_TEXTURE2D_DESC *td, BOOL staging)
{
    D3D11_TEXTURE2D_DESC d = *td; ID3D11Texture2D *t = NULL;
    d.MipLevels = 1; d.ArraySize = 1; d.SampleDesc.Count = 1; d.SampleDesc.Quality = 0; d.MiscFlags = 0;
    if (staging) { d.Usage = D3D11_USAGE_STAGING; d.BindFlags = 0; d.CPUAccessFlags = D3D11_CPU_ACCESS_READ; }
    else { d.Usage = D3D11_USAGE_DEFAULT; d.BindFlags = D3D11_BIND_SHADER_RESOURCE | D3D11_BIND_RENDER_TARGET; d.CPUAccessFlags = 0; }
    return SUCCEEDED(ID3D11Device_CreateTexture2D(c->dev, &d, NULL, &t)) ? t : NULL;
}

/* yangi kadr bo'lsa olinadi (videokarta yo'lida - c->gtex, protsessor yo'lida - c->frame); bo'lmasa oldingisi qoladi */
static void cap_grab(Cap *c, UINT wait_ms)
{
    if (!c->dup) { cap_reopen(c); if (!c->dup) return; }
    DXGI_OUTDUPL_FRAME_INFO fi; IDXGIResource *res = NULL; ID3D11Texture2D *tex = NULL;
    HRESULT hr = IDXGIOutputDuplication_AcquireNextFrame(c->dup, wait_ms, &fi, &res);
    if (hr == DXGI_ERROR_WAIT_TIMEOUT) {
        /* protsessor yo'li: oldingi nusxa tayyor bo'lsa - endi o'qiymiz (bir kadr kechikish, lekin o'yin kutib qolmaydi) */
        if (!c->gpu) { int p = c->si ^ 1; if (c->sfull[p]) { cap_cpu_copy(c, c->stg[p]); c->sfull[p] = 0; } }
        return;
    }
    if (FAILED(hr)) { cap_reopen(c); return; }
    BOOL first = c->gpu ? !c->gtex : !c->sfull[0] && !c->sfull[1];
    if ((fi.LastPresentTime.QuadPart || first) && SUCCEEDED(IDXGIResource_QueryInterface(res, &IID_ID3D11Texture2D, (void **)&tex))) {
        D3D11_TEXTURE2D_DESC td; ID3D11Texture2D_GetDesc(tex, &td);
        if (td.Format == DXGI_FORMAT_B8G8R8A8_UNORM || td.Format == DXGI_FORMAT_B8G8R8A8_UNORM_SRGB) {
            if (c->gpu) {
                if (td.Width != c->tw || td.Height != c->th) c->sizechg = TRUE;     /* o'yin o'lchamni almashtirdi - shu video saqlanadi */
                else {
                    /* har kadr yangi tekstura: siqgich oldingisini hali o'qiyotgan bo'lishi mumkin (namuna o'z havolasini ushlaydi) */
                    ID3D11Texture2D *t = tex_like(c, &td, FALSE);
                    if (t) { ID3D11DeviceContext_CopyResource(c->ctx, (ID3D11Resource *)t, (ID3D11Resource *)tex); SREL(c->gtex); c->gtex = t; }
                }
            } else {
                int i = c->si;
                if (c->stg[i]) { D3D11_TEXTURE2D_DESC sd; ID3D11Texture2D_GetDesc(c->stg[i], &sd); if (sd.Width != td.Width || sd.Height != td.Height || sd.Format != td.Format) { SREL(c->stg[i]); c->sfull[i] = 0; } }
                if (!c->stg[i]) c->stg[i] = tex_like(c, &td, TRUE);
                if (c->stg[i]) {
                    ID3D11DeviceContext_CopyResource(c->ctx, (ID3D11Resource *)c->stg[i], (ID3D11Resource *)tex);
                    c->sfull[i] = 1;
                    int p = i ^ 1;
                    if (c->sfull[p]) { cap_cpu_copy(c, c->stg[p]); c->sfull[p] = 0; }
                    else if (first) { cap_cpu_copy(c, c->stg[i]); c->sfull[i] = 0; }   /* birinchi kadr darhol */
                    c->si = p;
                }
            }
        }
        SREL(tex);
    }
    SREL(res);
    IDXGIOutputDuplication_ReleaseFrame(c->dup);
}

static void cap_close(Cap *c)
{
    SREL(c->stg[0]); SREL(c->stg[1]); SREL(c->gtex); SREL(c->dup); SREL(c->out1); SREL(c->ctx); SREL(c->dev);
    free(c->frame); free(c->xmap); free(c->ymap);
    ZeroMemory(c, sizeof(*c));
}

/* ---- ovoz: kompyuterda eshitilayotgan hamma narsa (o'yin, ovozli chat) ---- */
typedef struct {
    IAudioClient *ac; IAudioCaptureClient *cc;
    UINT rate, ch, bits, step;  BOOL flt;       /* manba formati; step - 96/192 kHz ni 48 kHz ga tushirish */
    UINT out_rate; ULONGLONG written;           /* yozilgan kadrlar (out_rate da) */
    short *buf; UINT cap;
    /* mikrofon (ixtiyoriy): o'yin ovoziga qo'shiladi */
    IAudioClient *mac; IAudioCaptureClient *mcc;
    UINT mrate, mch, mbits; BOOL mflt; double mstep, mpos; float mlast;
    short *mring; UINT mcap, mhead, mcount;
} Aud;

static BOOL aud_open(Aud *a)
{
    IMMDeviceEnumerator *en = NULL; IMMDevice *dev = NULL; WAVEFORMATEX *wf = NULL;
    BOOL ok = FALSE;
    if (FAILED(CoCreateInstance(&XC_CLSID_MMDevEnum, NULL, CLSCTX_ALL, &XC_IID_IMMDevEnum, (void **)&en))) return FALSE;
    if (SUCCEEDED(IMMDeviceEnumerator_GetDefaultAudioEndpoint(en, eRender, eConsole, &dev))
        && SUCCEEDED(IMMDevice_Activate(dev, &XC_IID_IAudioClient, CLSCTX_ALL, NULL, (void **)&a->ac))
        && SUCCEEDED(IAudioClient_GetMixFormat(a->ac, &wf))) {
        a->rate = wf->nSamplesPerSec; a->ch = wf->nChannels; a->bits = wf->wBitsPerSample;
        a->flt = wf->wFormatTag == WAVE_FORMAT_IEEE_FLOAT
              || (wf->wFormatTag == WAVE_FORMAT_EXTENSIBLE && IsEqualGUID(&((WAVEFORMATEXTENSIBLE *)wf)->SubFormat, &XC_SUBTYPE_FLOAT));
        a->step = 1;
        if (a->rate == 48000 || a->rate == 44100) a->step = 1;
        else if (a->rate % 48000 == 0) a->step = a->rate / 48000;
        else if (a->rate % 44100 == 0) a->step = a->rate / 44100;
        else a->step = 0;
        a->out_rate = a->step ? a->rate / a->step : 0;
        BOOL fmt_ok = a->step && a->ch >= 1 && ((a->flt && a->bits == 32) || (!a->flt && (a->bits == 16 || a->bits == 32)));
        if (fmt_ok && SUCCEEDED(IAudioClient_Initialize(a->ac, AUDCLNT_SHAREMODE_SHARED, AUDCLNT_STREAMFLAGS_LOOPBACK, 10000000, 0, wf, NULL))
            && SUCCEEDED(IAudioClient_GetService(a->ac, &XC_IID_IAudioCapture, (void **)&a->cc))
            && SUCCEEDED(IAudioClient_Start(a->ac))) ok = TRUE;
    }
    if (wf) CoTaskMemFree(wf);
    SREL(dev); SREL(en);
    if (!ok) { SREL(a->cc); SREL(a->ac); }
    return ok;
}

static short f2s(float v) { v *= 32767.0f; return (short)(v > 32767.0f ? 32767 : v < -32768.0f ? -32768 : v); }

static BOOL mic_open(Aud *a)
{
    IMMDeviceEnumerator *en = NULL; IMMDevice *dev = NULL; WAVEFORMATEX *wf = NULL;
    BOOL ok = FALSE;
    if (!a->out_rate || FAILED(CoCreateInstance(&XC_CLSID_MMDevEnum, NULL, CLSCTX_ALL, &XC_IID_IMMDevEnum, (void **)&en))) return FALSE;
    if (SUCCEEDED(IMMDeviceEnumerator_GetDefaultAudioEndpoint(en, eCapture, eCommunications, &dev))
        && SUCCEEDED(IMMDevice_Activate(dev, &XC_IID_IAudioClient, CLSCTX_ALL, NULL, (void **)&a->mac))
        && SUCCEEDED(IAudioClient_GetMixFormat(a->mac, &wf))) {
        a->mrate = wf->nSamplesPerSec; a->mch = wf->nChannels; a->mbits = wf->wBitsPerSample;
        a->mflt = wf->wFormatTag == WAVE_FORMAT_IEEE_FLOAT
               || (wf->wFormatTag == WAVE_FORMAT_EXTENSIBLE && IsEqualGUID(&((WAVEFORMATEXTENSIBLE *)wf)->SubFormat, &XC_SUBTYPE_FLOAT));
        a->mstep = (double)a->mrate / a->out_rate;          /* mikrofon chastotasi -> video chastotasi */
        a->mcap = a->out_rate * 2; a->mring = (short *)calloc(a->mcap, sizeof(short));
        BOOL fmt_ok = a->mring && a->mch >= 1 && a->mrate >= 8000 && ((a->mflt && a->mbits == 32) || (!a->mflt && (a->mbits == 16 || a->mbits == 32)));
        if (fmt_ok && SUCCEEDED(IAudioClient_Initialize(a->mac, AUDCLNT_SHAREMODE_SHARED, 0, 10000000, 0, wf, NULL))
            && SUCCEEDED(IAudioClient_GetService(a->mac, &XC_IID_IAudioCapture, (void **)&a->mcc))
            && SUCCEEDED(IAudioClient_Start(a->mac))) ok = TRUE;
    }
    if (wf) CoTaskMemFree(wf);
    SREL(dev); SREL(en);
    if (!ok) { SREL(a->mcc); SREL(a->mac); free(a->mring); a->mring = NULL; }
    return ok;
}

/* mikrofon paketlari -> bir kanalli 16 bit, video chastotasida halqa buferga */
static void mic_pump(Aud *a)
{
    UINT32 n = 0;
    while (a->mcc && SUCCEEDED(IAudioCaptureClient_GetNextPacketSize(a->mcc, &n)) && n) {
        BYTE *d = NULL; UINT32 fr = 0; DWORD fl = 0;
        if (FAILED(IAudioCaptureClient_GetBuffer(a->mcc, &d, &fr, &fl, NULL, NULL))) break;
        for (UINT32 i = 0; i < fr; i++) {
            float v;
            if (fl & AUDCLNT_BUFFERFLAGS_SILENT) v = 0;
            else if (a->mflt) v = ((const float *)d)[(size_t)i * a->mch];
            else if (a->mbits == 16) v = ((const short *)d)[(size_t)i * a->mch] / 32768.0f;
            else v = (float)(((const int *)d)[(size_t)i * a->mch] / 2147483648.0);
            /* oddiy chiziqli qayta namunalash */
            while (a->mpos <= 1.0) {
                float o = a->mlast + (v - a->mlast) * (float)a->mpos;
                short sv = f2s(o);
                if (a->mcount < a->mcap) { a->mring[(a->mhead + a->mcount) % a->mcap] = sv; a->mcount++; }
                else { a->mring[a->mhead] = sv; a->mhead = (a->mhead + 1) % a->mcap; }
                a->mpos += a->mstep;
            }
            a->mpos -= 1.0; a->mlast = v;
        }
        IAudioCaptureClient_ReleaseBuffer(a->mcc, fr);
    }
    if (a->mcount > a->out_rate / 4) {                         /* kechikish to'planmasin (ovoz tasvirdan orqada qolmasin) */
        UINT drop = a->mcount - a->out_rate / 20;
        a->mhead = (a->mhead + drop) % a->mcap; a->mcount -= drop;
    }
}

static void mic_mix(Aud *a, short *buf, UINT frames)
{
    if (!a->mcc) return;
    for (UINT i = 0; i < frames && a->mcount; i++) {
        int m = a->mring[a->mhead]; a->mhead = (a->mhead + 1) % a->mcap; a->mcount--;
        int l = buf[i * 2] + m, r = buf[i * 2 + 1] + m;
        buf[i * 2] = (short)(l > 32767 ? 32767 : l < -32768 ? -32768 : l);
        buf[i * 2 + 1] = (short)(r > 32767 ? 32767 : r < -32768 ? -32768 : r);
    }
}

static void aud_close(Aud *a)
{
    if (a->ac) IAudioClient_Stop(a->ac);
    if (a->mac) IAudioClient_Stop(a->mac);
    SREL(a->cc); SREL(a->ac); SREL(a->mcc); SREL(a->mac);
    free(a->buf); free(a->mring); ZeroMemory(a, sizeof(*a));
}

/* ---- yozuvchi (Media Foundation Sink Writer) ---- */
typedef struct { IMFSinkWriter *w; DWORD vs, as; BOOL audio; } Enc;

static IMFMediaType *mt_new(void) { IMFMediaType *t = NULL; return SUCCEEDED(rf.MFCreateMediaType(&t)) ? t : NULL; }
#define PACK2(a, b) (((UINT64)(a) << 32) | (UINT32)(b))

/* mgr - videokarta yo'li (teksturalar to'g'ridan-to'g'ri siqgichga); hw - videokarta siqgichi (protsessor yo'lida ham) */
static BOOL enc_open(Enc *e, const wchar_t *path, const Cap *c, const Aud *a, BOOL hw, IMFDXGIDeviceManager *mgr)
{
    IMFAttributes *at = NULL; IMFMediaType *t = NULL;
    HRESULT hr = rf.MFCreateAttributes(&at, 3);
    if (SUCCEEDED(hr) && mgr) IMFAttributes_SetUnknown(at, &MF_SINK_WRITER_D3D_MANAGER, (IUnknown *)mgr);
    if (SUCCEEDED(hr)) { IMFAttributes_SetUINT32(at, &MF_READWRITE_ENABLE_HARDWARE_TRANSFORMS, hw || mgr ? 1 : 0); IMFAttributes_SetGUID(at, &MF_TRANSCODE_CONTAINERTYPE, &MFTranscodeContainerType_MPEG4); }
    if (SUCCEEDED(hr)) hr = rf.MFCreateSinkWriterFromURL(path, NULL, at, &e->w);
    SREL(at);
    if (FAILED(hr)) return FALSE;
    /* tiniq: 1080p60 ~25 Mbit/s, 1080p30 ~16 Mbit/s (YouTube tavsiyasidan yuqori) */
    /* 1080p60 ~25 Mbit/s (yuqori), 1080p30 ~8 Mbit/s (o'rtacha), 720p30 ~2.3 Mbit/s (kichik) */
    /* High profil + o'zgaruvchan bitreyt: CS 1.6 tasviri oddiy - kamroq bitreytda ham tiniq.
     * 1080p60 ~15 Mbit/s (~110 MB/daq), 1080p30 ~5 Mbit/s (~40 MB/daq), 720p30 ~1.7 Mbit/s (~13 MB/daq) */
    UINT32 br = (UINT32)((ULONGLONG)c->tw * c->th * c->fps / (g_vq == 2 ? 8 : g_vq == 1 ? 12 : 16));
    if (br > 50000000) br = 50000000;
    if (br < 1200000) br = 1200000;
    /* tasvir: chiqish H.264, kirish RGB32 (tepadan pastga) - rang o'zgartirgichni Sink Writer o'zi qo'yadi */
    hr = (t = mt_new()) ? S_OK : E_FAIL;
    if (SUCCEEDED(hr)) {
        IMFMediaType_SetGUID(t, &MF_MT_MAJOR_TYPE, &MFMediaType_Video); IMFMediaType_SetGUID(t, &MF_MT_SUBTYPE, &MFVideoFormat_H264);
        IMFMediaType_SetUINT32(t, &MF_MT_AVG_BITRATE, br); IMFMediaType_SetUINT32(t, &MF_MT_INTERLACE_MODE, MFVideoInterlace_Progressive);
        IMFMediaType_SetUINT64(t, &MF_MT_FRAME_SIZE, PACK2(c->tw, c->th)); IMFMediaType_SetUINT64(t, &MF_MT_FRAME_RATE, PACK2(c->fps, 1));
        IMFMediaType_SetUINT64(t, &MF_MT_PIXEL_ASPECT_RATIO, PACK2(1, 1));
        IMFMediaType_SetUINT32(t, &MF_MT_MPEG2_PROFILE, 100 /* eAVEncH264VProfile_High */);
        hr = IMFSinkWriter_AddStream(e->w, t, &e->vs);
        if (FAILED(hr)) { IMFMediaType_DeleteItem(t, &MF_MT_MPEG2_PROFILE); hr = IMFSinkWriter_AddStream(e->w, t, &e->vs); }   /* High ni bilmaydigan siqgich */
    }
    SREL(t);
    if (SUCCEEDED(hr)) hr = (t = mt_new()) ? S_OK : E_FAIL;
    if (SUCCEEDED(hr)) {
        IMFMediaType_SetGUID(t, &MF_MT_MAJOR_TYPE, &MFMediaType_Video); IMFMediaType_SetGUID(t, &MF_MT_SUBTYPE, &MFVideoFormat_RGB32);
        IMFMediaType_SetUINT32(t, &MF_MT_INTERLACE_MODE, MFVideoInterlace_Progressive);
        IMFMediaType_SetUINT64(t, &MF_MT_FRAME_SIZE, PACK2(c->tw, c->th)); IMFMediaType_SetUINT64(t, &MF_MT_FRAME_RATE, PACK2(c->fps, 1));
        IMFMediaType_SetUINT64(t, &MF_MT_PIXEL_ASPECT_RATIO, PACK2(1, 1));
        IMFMediaType_SetUINT32(t, &MF_MT_DEFAULT_STRIDE, c->tw * 4);
        hr = IMFSinkWriter_SetInputMediaType(e->w, e->vs, t, NULL);
    }
    SREL(t);
    if (SUCCEEDED(hr)) {                    /* bo'lmasa - siqgichning o'z rejimi (o'rtacha bitreyt baribir shu) */
        ICodecAPI *api = NULL;
        if (SUCCEEDED(IMFSinkWriter_GetServiceForStream(e->w, e->vs, &GUID_NULL, &XC_IID_ICodecAPI, (void **)&api)) && api) {
            VARIANT v; ZeroMemory(&v, sizeof(v)); v.vt = VT_UI4;   /* VariantInit emas - oleaut32 kerak bo'lmasin */
            v.ulVal = 2;  ICodecAPI_SetValue(api, &XC_CAPI_RateControl, &v);   /* eAVEncCommonRateControlMode_UnconstrainedVBR */
            v.ulVal = br; ICodecAPI_SetValue(api, &XC_CAPI_MeanBitRate, &v);
            v.ulVal = c->fps * 2; ICodecAPI_SetValue(api, &XC_CAPI_GOPSize, &v);   /* har 2 soniyada kalit kadr - kesish/klip shu nuqtalardan */
            v.ulVal = 0; ICodecAPI_SetValue(api, &XC_CAPI_BFrames, &v);              /* B-kadrsiz - qayta siqmasdan birlashtirish uchun */
            SREL(api);
        }
    }
    /* ovoz: AAC 192 kbit/s; kirish 16 bit stereo PCM. Ovoz qo'shilmasa ham video yoziladi */
    e->audio = FALSE;
    if (SUCCEEDED(hr) && a->cc) {
        IMFMediaType *o = mt_new(), *i = mt_new();
        if (o && i) {
            IMFMediaType_SetGUID(o, &MF_MT_MAJOR_TYPE, &MFMediaType_Audio); IMFMediaType_SetGUID(o, &MF_MT_SUBTYPE, &MFAudioFormat_AAC);
            IMFMediaType_SetUINT32(o, &MF_MT_AUDIO_BITS_PER_SAMPLE, 16); IMFMediaType_SetUINT32(o, &MF_MT_AUDIO_SAMPLES_PER_SECOND, a->out_rate);
            IMFMediaType_SetUINT32(o, &MF_MT_AUDIO_NUM_CHANNELS, 2); IMFMediaType_SetUINT32(o, &MF_MT_AUDIO_AVG_BYTES_PER_SECOND, 24000);
            IMFMediaType_SetGUID(i, &MF_MT_MAJOR_TYPE, &MFMediaType_Audio); IMFMediaType_SetGUID(i, &MF_MT_SUBTYPE, &MFAudioFormat_PCM);
            IMFMediaType_SetUINT32(i, &MF_MT_AUDIO_BITS_PER_SAMPLE, 16); IMFMediaType_SetUINT32(i, &MF_MT_AUDIO_SAMPLES_PER_SECOND, a->out_rate);
            IMFMediaType_SetUINT32(i, &MF_MT_AUDIO_NUM_CHANNELS, 2); IMFMediaType_SetUINT32(i, &MF_MT_AUDIO_BLOCK_ALIGNMENT, 4);
            IMFMediaType_SetUINT32(i, &MF_MT_AUDIO_AVG_BYTES_PER_SECOND, a->out_rate * 4);
            if (SUCCEEDED(IMFSinkWriter_AddStream(e->w, o, &e->as)) && SUCCEEDED(IMFSinkWriter_SetInputMediaType(e->w, e->as, i, NULL))) e->audio = TRUE;
        }
        SREL(o); SREL(i);
    }
    if (SUCCEEDED(hr)) hr = IMFSinkWriter_BeginWriting(e->w);
    if (FAILED(hr)) { SREL(e->w); return FALSE; }
    return TRUE;
}

static BOOL enc_write(Enc *e, DWORD stream, const void *data, DWORD bytes, LONGLONG t, LONGLONG dur)
{
    IMFMediaBuffer *b = NULL; IMFSample *s = NULL; BYTE *p = NULL;
    HRESULT hr = rf.MFCreateMemoryBuffer(bytes, &b);
    if (SUCCEEDED(hr)) hr = IMFMediaBuffer_Lock(b, &p, NULL, NULL);
    if (SUCCEEDED(hr)) { if (data) memcpy(p, data, bytes); else memset(p, 0, bytes); IMFMediaBuffer_Unlock(b); hr = IMFMediaBuffer_SetCurrentLength(b, bytes); }
    if (SUCCEEDED(hr)) hr = rf.MFCreateSample(&s);
    if (SUCCEEDED(hr)) hr = IMFSample_AddBuffer(s, b);
    if (SUCCEEDED(hr)) hr = IMFSample_SetSampleTime(s, t);
    if (SUCCEEDED(hr)) hr = IMFSample_SetSampleDuration(s, dur);
    if (SUCCEEDED(hr)) hr = IMFSinkWriter_WriteSample(e->w, stream, s);
    SREL(s); SREL(b);
    return SUCCEEDED(hr);
}

/* videokarta yo'li: tekstura nusxalanmasdan siqgichga beriladi */
static BOOL enc_write_tex(Enc *e, ID3D11Texture2D *tex, LONGLONG t, LONGLONG dur)
{
    IMFMediaBuffer *b = NULL; IMF2DBuffer *b2 = NULL; IMFSample *s = NULL; DWORD len = 0;
    HRESULT hr = rf.MFCreateDXGISurfaceBuffer(&IID_ID3D11Texture2D, (IUnknown *)tex, 0, FALSE, &b);
    if (SUCCEEDED(hr)) hr = IMFMediaBuffer_QueryInterface(b, &IID_IMF2DBuffer, (void **)&b2);
    if (SUCCEEDED(hr)) hr = IMF2DBuffer_GetContiguousLength(b2, &len);
    if (SUCCEEDED(hr)) hr = IMFMediaBuffer_SetCurrentLength(b, len);
    if (SUCCEEDED(hr)) hr = rf.MFCreateSample(&s);
    if (SUCCEEDED(hr)) hr = IMFSample_AddBuffer(s, b);
    if (SUCCEEDED(hr)) hr = IMFSample_SetSampleTime(s, t);
    if (SUCCEEDED(hr)) hr = IMFSample_SetSampleDuration(s, dur);
    if (SUCCEEDED(hr)) hr = IMFSinkWriter_WriteSample(e->w, e->vs, s);
    SREL(s); SREL(b2); SREL(b);
    return SUCCEEDED(hr);
}

static BOOL enc_frame(Enc *e, Cap *c, LONGLONG t, LONGLONG dur)
{
    if (c->gpu) return c->gtex ? enc_write_tex(e, c->gtex, t, dur) : TRUE;   /* hali kadr yo'q - o'tkazib yuboramiz */
    return enc_write(e, e->vs, c->frame, c->tw * c->th * 4, t, dur);
}


/* WASAPI paketlarini 16 bit stereo ga aylantirib yozadi; jimlikda (paket kelmaydi) vaqt bo'yicha sukunat qo'shadi */
static void aud_pump(Aud *a, Enc *e, ULONGLONG want)
{
    UINT32 n = 0;
    if (a->mcc) mic_pump(a);
    while (a->cc && SUCCEEDED(IAudioCaptureClient_GetNextPacketSize(a->cc, &n)) && n) {
        BYTE *d = NULL; UINT32 fr = 0; DWORD fl = 0;
        if (FAILED(IAudioCaptureClient_GetBuffer(a->cc, &d, &fr, &fl, NULL, NULL))) break;
        UINT outn = a->step ? fr / a->step : 0;
        if (outn > a->cap) { free(a->buf); a->cap = outn + 4096; a->buf = (short *)malloc(sizeof(short) * 2 * a->cap); if (!a->buf) a->cap = 0; }
        if (a->buf && outn) {
            for (UINT i = 0; i < outn; i++) {
                UINT src = i * a->step, c1 = a->ch > 1 ? 1 : 0;
                short l, r;
                if (fl & AUDCLNT_BUFFERFLAGS_SILENT) l = r = 0;
                else if (a->flt) { const float *f = (const float *)d + (size_t)src * a->ch; l = f2s(f[0]); r = f2s(f[c1]); }
                else if (a->bits == 16) { const short *s = (const short *)d + (size_t)src * a->ch; l = s[0]; r = s[c1]; }
                else { const int *s = (const int *)d + (size_t)src * a->ch; l = (short)(s[0] >> 16); r = (short)(s[c1] >> 16); }
                a->buf[i * 2] = l; a->buf[i * 2 + 1] = r;
            }
            mic_mix(a, a->buf, outn);
            if (e->audio) enc_write(e, e->as, a->buf, outn * 4, (LONGLONG)(a->written * 10000000ULL / a->out_rate), (LONGLONG)(outn * 10000000ULL / a->out_rate));
            a->written += outn;
        }
        IAudioCaptureClient_ReleaseBuffer(a->cc, fr);
    }
    /* hech narsa eshitilmayotgan bo'lsa Windows paket bermaydi - ovoz videodan orqada qolmasin */
    if (e->audio && want > a->written + a->out_rate / 5) {
        ULONGLONG gap = want - a->written;
        while (gap) {
            UINT chunk = gap > a->out_rate / 10 ? a->out_rate / 10 : (UINT)gap;
            const short *data = NULL;                      /* o'yin jim - lekin mikrofon bo'lsa uning ovozi */
            if (a->mcc) {
                if (chunk > a->cap) { free(a->buf); a->cap = chunk + 4096; a->buf = (short *)malloc(sizeof(short) * 2 * a->cap); if (!a->buf) a->cap = 0; }
                if (a->buf) { memset(a->buf, 0, (size_t)chunk * 4); mic_mix(a, a->buf, chunk); data = a->buf; }
            }
            enc_write(e, e->as, data, chunk * 4, (LONGLONG)(a->written * 10000000ULL / a->out_rate), (LONGLONG)(chunk * 10000000ULL / a->out_rate));
            a->written += chunk; gap -= chunk;
        }
    }
}

/* ---- qayta siqmasdan birlashtirish / kesish (Source Reader -> Sink Writer, "passthrough"): bir necha soniyada tayyor, sifat yo'qolmaydi.
 *      Har bo'lakda from/to (100 ns, 0 - cheklovsiz): boshlanish eng yaqin oldingi kalit kadrdan (har 2 soniyada).
 *      Bir videoning bir necha bo'lagi ketma-ket qo'yilsa - o'rtasidagi qism kesib tashlanadi (muharrirdagi qaychi). ---- */
typedef struct { const wchar_t *src; LONGLONG from, to; } RemuxPart;
static BOOL remux_parts(const RemuxPart *parts, int n, const wchar_t *dst, LONGLONG *outdur)
{
    IMFAttributes *at = NULL; IMFSinkWriter *w = NULL;
    DWORD ov = 0, oa = 0; BOOL haveA = FALSE, began = FALSE, ok = FALSE;
    LONGLONG off = 0;
    if (!rf.MFCreateSourceReaderFromURL || n < 1) return FALSE;
    if (FAILED(rf.MFCreateAttributes(&at, 1))) return FALSE;
    IMFAttributes_SetGUID(at, &MF_TRANSCODE_CONTAINERTYPE, &MFTranscodeContainerType_MPEG4);
    HRESULT hr = rf.MFCreateSinkWriterFromURL(dst, NULL, at, &w);
    SREL(at);
    if (FAILED(hr)) return FALSE;
    for (int i = 0; i < n; i++) {
        IMFSourceReader *r = NULL;
        LONGLONG from = parts[i].from, to = parts[i].to;
        if (FAILED(rf.MFCreateSourceReaderFromURL(parts[i].src, NULL, &r))) continue;
        /* oqimlar: birinchi video va birinchi ovoz */
        int vi = -1, ai = -1;
        for (DWORD si = 0; si < 8; si++) {
            IMFMediaType *t = NULL; GUID mj;
            if (FAILED(IMFSourceReader_GetNativeMediaType(r, si, 0, &t))) break;
            if (SUCCEEDED(IMFMediaType_GetGUID(t, &MF_MT_MAJOR_TYPE, &mj))) {
                if (vi < 0 && IsEqualGUID(&mj, &MFMediaType_Video)) vi = (int)si;
                else if (ai < 0 && IsEqualGUID(&mj, &MFMediaType_Audio)) ai = (int)si;
            }
            SREL(t);
        }
        if (vi < 0) { SREL(r); continue; }
        if (!began) {
            IMFMediaType *tv = NULL, *ta = NULL;
            if (SUCCEEDED(IMFSourceReader_GetNativeMediaType(r, vi, 0, &tv)) && SUCCEEDED(IMFSinkWriter_AddStream(w, tv, &ov))
                && SUCCEEDED(IMFSinkWriter_SetInputMediaType(w, ov, tv, NULL))) {
                if (ai >= 0 && SUCCEEDED(IMFSourceReader_GetNativeMediaType(r, ai, 0, &ta)) && SUCCEEDED(IMFSinkWriter_AddStream(w, ta, &oa))
                    && SUCCEEDED(IMFSinkWriter_SetInputMediaType(w, oa, ta, NULL))) haveA = TRUE;
                began = SUCCEEDED(IMFSinkWriter_BeginWriting(w));
            }
            SREL(tv); SREL(ta);
            if (!began) { SREL(r); break; }
        }
        IMFSourceReader_SetStreamSelection(r, MF_SOURCE_READER_ALL_STREAMS, FALSE);
        IMFSourceReader_SetStreamSelection(r, vi, TRUE);
        if (haveA && ai >= 0) IMFSourceReader_SetStreamSelection(r, ai, TRUE);
        if (from > 0) { PROPVARIANT pv; ZeroMemory(&pv, sizeof(pv)); pv.vt = VT_I8; pv.hVal.QuadPart = from; IMFSourceReader_SetCurrentPosition(r, &GUID_NULL, &pv); }
        LONGLONG base = -1, last = off;
        BOOL vend = FALSE, aend = !(haveA && ai >= 0);
        while (!vend || !aend) {
            DWORD idx = 0, fl = 0; LONGLONG ts = 0; IMFSample *smp = NULL;
            if (FAILED(IMFSourceReader_ReadSample(r, MF_SOURCE_READER_ANY_STREAM, 0, &idx, &fl, &ts, &smp))) break;
            BOOL isv = (int)idx == vi;
            if (fl & MF_SOURCE_READERF_ENDOFSTREAM) { if (isv) vend = TRUE; else aend = TRUE; }
            if (!smp) continue;
            if (to > 0 && ts > to) { if (isv) vend = TRUE; else aend = TRUE; SREL(smp); continue; }
            if (base < 0) base = ts;
            LONGLONG nt = ts - base + off, dur = 0;
            if (nt >= off) {
                IMFSample_SetSampleTime(smp, nt);
                IMFSample_GetSampleDuration(smp, &dur);
                if (SUCCEEDED(IMFSinkWriter_WriteSample(w, isv ? ov : oa, smp))) { ok = TRUE; if (nt + dur > last) last = nt + dur; }
            }
            SREL(smp);
        }
        off = last;
        SREL(r);
    }
    if (began && FAILED(IMFSinkWriter_Finalize(w))) ok = FALSE;
    SREL(w);
    if (outdur) *outdur = off;
    if (!ok) DeleteFileW(dst);
    return ok;
}
/* ---- ulashish uchun kichraytirish: katta videoni sayt va Telegram'ga sig'adigan (45 MB gacha) qilib qayta siqish.
 * Bitreyt video uzunligidan hisoblanadi; 720p (manba kichikroq bo'lsa - o'z o'lchami), 60 kadr bo'lsa 30 ga, ovoz AAC 128 kbit.
 * Juda uzun video (sifatli sig'maydi) - XC_TC_LONG: o'yinchiga qaychi bilan qisqartirish aytiladi */
#define XC_TC_OK 0
#define XC_TC_FAIL 1
#define XC_TC_LONG 2
static int g_tc_err = 0;                       /* qaysi qadamda to'xtadi (diagnostika) */
static int transcode_small(const wchar_t *src, const wchar_t *dst, ULONGLONG maxBytes, double kbps_scale)
{
    IMFAttributes *ra = NULL, *wa = NULL; IMFSourceReader *r = NULL; IMFSinkWriter *w = NULL;
    IMFMediaType *nv = NULL, *ov = NULL, *iv = NULL, *oa = NULL, *ia = NULL, *cur = NULL;
    int res = XC_TC_FAIL; DWORD sv = 0, sa = 0; BOOL haveA = FALSE, began = FALSE;
    if (!rf.MFCreateSourceReaderFromURL || FAILED(rf.MFCreateAttributes(&ra, 2))) return XC_TC_FAIL;
    IMFAttributes_SetUINT32(ra, &MF_SOURCE_READER_ENABLE_ADVANCED_VIDEO_PROCESSING, TRUE);   /* Windows 8+: o'lchamni o'zgartirish */
    if (FAILED(rf.MFCreateSourceReaderFromURL(src, ra, &r))) {
        IMFAttributes_DeleteAllItems(ra); IMFAttributes_SetUINT32(ra, &MF_SOURCE_READER_ENABLE_VIDEO_PROCESSING, TRUE);   /* Windows 7 */
        if (FAILED(rf.MFCreateSourceReaderFromURL(src, ra, &r))) { g_tc_err = 1; goto done; }
    }
    PROPVARIANT pv; ZeroMemory(&pv, sizeof(pv));
    if (FAILED(IMFSourceReader_GetPresentationAttribute(r, MF_SOURCE_READER_MEDIASOURCE, &MF_PD_DURATION, &pv))) { g_tc_err = 2; goto done; }
    double dur = pv.uhVal.QuadPart / 1e7;
    if (dur < 1) { g_tc_err = 3; goto done; }
    UINT64 fs = 0, fr = 0;
    if (FAILED(IMFSourceReader_GetNativeMediaType(r, MF_SOURCE_READER_FIRST_VIDEO_STREAM, 0, &nv))) { g_tc_err = 4; goto done; }
    IMFMediaType_GetUINT64(nv, &MF_MT_FRAME_SIZE, &fs); IMFMediaType_GetUINT64(nv, &MF_MT_FRAME_RATE, &fr);
    UINT32 sw = (UINT32)(fs >> 32), sh = (UINT32)fs, fn = (UINT32)(fr >> 32), fd = (UINT32)fr;
    if (!sw || !sh) { g_tc_err = 5; goto done; }
    double fps = fn && fd ? (double)fn / fd : 30.0;
    /* bitreyt: 45 MB ning 92% i (konteyner uchun zaxira), ovoz 128 kbit */
    double vbps = maxBytes * 8.0 * 0.92 / dur - 128000.0;
    vbps *= kbps_scale;
    if (vbps < 700000) { res = XC_TC_LONG; { g_tc_err = 6; goto done; } }   /* 720p da bundan past - xira bo'ladi */
    if (vbps > 6000000) vbps = 6000000;
    UINT32 th = sh > 720 ? 720 : sh;
    if (vbps < 1400000 && th > 540) th = 540;
    UINT32 tw = (UINT32)((double)sw * th / sh + 0.5) & ~1u; th &= ~1u;
    BOOL halve = fps > 45 && vbps < 4500000;            /* 60 kadr - 30 ga: bir xil hajmda tiniqroq */
    /* o'quvchi: NV12, kerakli o'lchamda (eski Windows o'lcham o'zgartira olmasa - asl o'lchamda) */
    if (FAILED(rf.MFCreateMediaType(&iv))) { g_tc_err = 7; goto done; }
    IMFMediaType_SetGUID(iv, &MF_MT_MAJOR_TYPE, &MFMediaType_Video); IMFMediaType_SetGUID(iv, &MF_MT_SUBTYPE, &MFVideoFormat_NV12);
    IMFMediaType_SetUINT64(iv, &MF_MT_FRAME_SIZE, ((UINT64)tw << 32) | th);
    if (FAILED(IMFSourceReader_SetCurrentMediaType(r, MF_SOURCE_READER_FIRST_VIDEO_STREAM, NULL, iv))) {
        tw = sw & ~1u; th = sh & ~1u;
        IMFMediaType_SetUINT64(iv, &MF_MT_FRAME_SIZE, ((UINT64)tw << 32) | th);
        if (FAILED(IMFSourceReader_SetCurrentMediaType(r, MF_SOURCE_READER_FIRST_VIDEO_STREAM, NULL, iv))) { g_tc_err = 8; goto done; }
    }
    if (FAILED(IMFSourceReader_GetCurrentMediaType(r, MF_SOURCE_READER_FIRST_VIDEO_STREAM, &cur))) { g_tc_err = 9; goto done; }
    /* yozuvchi */
    if (FAILED(rf.MFCreateAttributes(&wa, 2))) { g_tc_err = 10; goto done; }
    IMFAttributes_SetGUID(wa, &MF_TRANSCODE_CONTAINERTYPE, &MFTranscodeContainerType_MPEG4);
    IMFAttributes_SetUINT32(wa, &MF_READWRITE_ENABLE_HARDWARE_TRANSFORMS, TRUE);
    if (FAILED(rf.MFCreateSinkWriterFromURL(dst, NULL, wa, &w))) { g_tc_err = 11; goto done; }
    if (FAILED(rf.MFCreateMediaType(&ov))) { g_tc_err = 12; goto done; }
    IMFMediaType_SetGUID(ov, &MF_MT_MAJOR_TYPE, &MFMediaType_Video); IMFMediaType_SetGUID(ov, &MF_MT_SUBTYPE, &MFVideoFormat_H264);
    IMFMediaType_SetUINT32(ov, &MF_MT_AVG_BITRATE, (UINT32)vbps);
    IMFMediaType_SetUINT32(ov, &MF_MT_INTERLACE_MODE, MFVideoInterlace_Progressive);
    IMFMediaType_SetUINT32(ov, &MF_MT_MPEG2_PROFILE, 77 /* eAVEncH264VProfile_Main */);   /* telefonlarda ham ochiladi */
    IMFMediaType_SetUINT64(ov, &MF_MT_FRAME_SIZE, ((UINT64)tw << 32) | th);
    { UINT32 on = halve ? fn : (fn ? fn : 30), od = halve ? fd * 2 : (fd ? fd : 1); IMFMediaType_SetUINT64(ov, &MF_MT_FRAME_RATE, ((UINT64)on << 32) | od); }
    IMFMediaType_SetUINT64(ov, &MF_MT_PIXEL_ASPECT_RATIO, ((UINT64)1 << 32) | 1);
    if (FAILED(IMFSinkWriter_AddStream(w, ov, &sv))) { g_tc_err = 13; goto done; }
    {   /* siqgichga kiradigan format: NV12 (videokarta siqgichlari), bo'lmasa I420 / YUY2 (Microsoft dasturiy siqgichi) */
        static const GUID *subs[3] = { &MFVideoFormat_NV12, &MFVideoFormat_I420, &MFVideoFormat_YUY2 };
        BOOL inok = FALSE;
        for (int si = 0; si < 3 && !inok; si++) {
            if (si) {
                SREL(cur);
                IMFMediaType_SetGUID(iv, &MF_MT_SUBTYPE, subs[si]);
                if (FAILED(IMFSourceReader_SetCurrentMediaType(r, MF_SOURCE_READER_FIRST_VIDEO_STREAM, NULL, iv))
                    || FAILED(IMFSourceReader_GetCurrentMediaType(r, MF_SOURCE_READER_FIRST_VIDEO_STREAM, &cur))) continue;
            }
            IMFMediaType_SetUINT32(cur, &MF_MT_INTERLACE_MODE, MFVideoInterlace_Progressive);
            IMFMediaType_SetUINT64(cur, &MF_MT_PIXEL_ASPECT_RATIO, ((UINT64)1 << 32) | 1);
            IMFMediaType_SetUINT64(cur, &MF_MT_FRAME_SIZE, ((UINT64)tw << 32) | th);
            { UINT32 on = fn ? fn : 30, od = fd ? fd : 1; if (halve) od *= 2; IMFMediaType_SetUINT64(cur, &MF_MT_FRAME_RATE, ((UINT64)on << 32) | od); }
            inok = SUCCEEDED(IMFSinkWriter_SetInputMediaType(w, sv, cur, NULL));
        }
        if (!inok) { g_tc_err = 14; goto done; }
    }
    /* ovoz: PCM 16 bit -> AAC 128 kbit (bo'lmasa - ovozsiz) */
    if (SUCCEEDED(rf.MFCreateMediaType(&ia))) {
        IMFMediaType_SetGUID(ia, &MF_MT_MAJOR_TYPE, &MFMediaType_Audio); IMFMediaType_SetGUID(ia, &MF_MT_SUBTYPE, &MFAudioFormat_PCM);
        IMFMediaType_SetUINT32(ia, &MF_MT_AUDIO_BITS_PER_SAMPLE, 16);
        IMFMediaType *ca = NULL; UINT32 ch = 0, sr = 0;
        if (SUCCEEDED(IMFSourceReader_SetCurrentMediaType(r, MF_SOURCE_READER_FIRST_AUDIO_STREAM, NULL, ia))
            && SUCCEEDED(IMFSourceReader_GetCurrentMediaType(r, MF_SOURCE_READER_FIRST_AUDIO_STREAM, &ca))
            && SUCCEEDED(IMFMediaType_GetUINT32(ca, &MF_MT_AUDIO_NUM_CHANNELS, &ch)) && SUCCEEDED(IMFMediaType_GetUINT32(ca, &MF_MT_AUDIO_SAMPLES_PER_SECOND, &sr))
            && (sr == 44100 || sr == 48000) && ch >= 1 && ch <= 2 && SUCCEEDED(rf.MFCreateMediaType(&oa))) {
            IMFMediaType_SetGUID(oa, &MF_MT_MAJOR_TYPE, &MFMediaType_Audio); IMFMediaType_SetGUID(oa, &MF_MT_SUBTYPE, &MFAudioFormat_AAC);
            IMFMediaType_SetUINT32(oa, &MF_MT_AUDIO_BITS_PER_SAMPLE, 16); IMFMediaType_SetUINT32(oa, &MF_MT_AUDIO_SAMPLES_PER_SECOND, sr);
            IMFMediaType_SetUINT32(oa, &MF_MT_AUDIO_NUM_CHANNELS, ch); IMFMediaType_SetUINT32(oa, &MF_MT_AUDIO_AVG_BYTES_PER_SECOND, 16000);
            haveA = SUCCEEDED(IMFSinkWriter_AddStream(w, oa, &sa)) && SUCCEEDED(IMFSinkWriter_SetInputMediaType(w, sa, ca, NULL));
        }
        SREL(ca);
    }
    IMFSourceReader_SetStreamSelection(r, MF_SOURCE_READER_ALL_STREAMS, FALSE);
    IMFSourceReader_SetStreamSelection(r, MF_SOURCE_READER_FIRST_VIDEO_STREAM, TRUE);
    if (haveA) IMFSourceReader_SetStreamSelection(r, MF_SOURCE_READER_FIRST_AUDIO_STREAM, TRUE);
    if (FAILED(IMFSinkWriter_BeginWriting(w))) { g_tc_err = 15; goto done; }
    began = TRUE;
    {
        LONGLONG base = -1, nextv = 0, step = halve ? (LONGLONG)(2e7 / fps) : 0;
        BOOL vend = FALSE, aend = !haveA, wrote = FALSE;
        while (!vend || !aend) {
            DWORD idx = 0, fl = 0; LONGLONG ts = 0; IMFSample *smp = NULL;
            if (FAILED(IMFSourceReader_ReadSample(r, MF_SOURCE_READER_ANY_STREAM, 0, &idx, &fl, &ts, &smp))) break;
            BOOL isv = idx == (DWORD)MF_SOURCE_READER_FIRST_VIDEO_STREAM || !haveA ? TRUE : FALSE;
            { IMFMediaType *mt = NULL; GUID mj; if (SUCCEEDED(IMFSourceReader_GetCurrentMediaType(r, idx, &mt))) { if (SUCCEEDED(IMFMediaType_GetGUID(mt, &MF_MT_MAJOR_TYPE, &mj))) isv = IsEqualGUID(&mj, &MFMediaType_Video); SREL(mt); } }
            if (fl & MF_SOURCE_READERF_ENDOFSTREAM) { if (isv) vend = TRUE; else aend = TRUE; }
            if (!smp) continue;
            if (base < 0) base = ts;
            LONGLONG nt = ts - base;
            if (nt < 0) { SREL(smp); continue; }
            if (isv && step) {
                if (nt + step / 4 < nextv) { SREL(smp); continue; }   /* har ikkinchi kadr */
                nextv = nt + step; IMFSample_SetSampleDuration(smp, step);
            }
            IMFSample_SetSampleTime(smp, nt);
            if (SUCCEEDED(IMFSinkWriter_WriteSample(w, isv ? sv : sa, smp))) wrote = TRUE;
            SREL(smp);
        }
        if (wrote) res = XC_TC_OK;
    }
done:
    if (began && FAILED(IMFSinkWriter_Finalize(w))) res = XC_TC_FAIL;
    SREL(w); SREL(r); SREL(ra); SREL(wa); SREL(nv); SREL(ov); SREL(iv); SREL(oa); SREL(ia); SREL(cur);
    if (res != XC_TC_OK) DeleteFileW(dst);
    return res;
}
static BOOL remux(const wchar_t *const *src, int n, const wchar_t *dst, LONGLONG from, LONGLONG to, LONGLONG *outdur)
{
    RemuxPart p[16];
    if (n < 1 || n > 16) return FALSE;
    for (int i = 0; i < n; i++) { p[i].src = src[i]; p[i].from = n == 1 ? from : 0; p[i].to = n == 1 ? to : 0; }
    return remux_parts(p, n, dst, outdur);
}

static void rec_beep(int kind)          /* 1 - boshlandi, 0 - saqlandi, -1 - xato */
{
    if (kind > 0) { Beep(1200, 70); Beep(1600, 90); }
    else if (kind == 0) { Beep(1600, 70); Beep(1000, 120); }
    else { Beep(400, 300); }
}

/* ---- ekrandagi belgi: yozilyapti / saqlandi / xato. Videoga tushmaydi (WDA_EXCLUDEFROMCAPTURE, Windows 10 2004+);
 *      eski Windows'da "REC" faqat 3 soniya ko'rinadi. Oyna fokusni olmaydi va sichqonchani o'tkazadi - o'yin yig'ilib qolmaydi. ---- */
#define WM_REC_STATE (WM_APP + 2)
static HWND g_ov = NULL;
static int g_ov_mode = 0;                /* 0 - yashirin, 1 - yozilyapti, 2 - saqlandi, 3 - xato, 4 - klip saqlandi, 5 - F9 o'chiq, 6 - kesildi */
static DWORD g_ov_t0 = 0;
static BOOL g_ov_excl = FALSE;          /* videodan chiqarib bo'ldimi */

static LRESULT CALLBACK ov_proc(HWND h, UINT m, WPARAM w, LPARAM l)
{
    if (m == WM_PAINT) {
        PAINTSTRUCT ps; HDC dc = BeginPaint(h, &ps); RECT r; GetClientRect(h, &r);
        HBRUSH bg = CreateSolidBrush(RGB(22, 10, 13)), red = CreateSolidBrush(g_ov_mode == 2 || g_ov_mode == 4 || g_ov_mode == 6 ? RGB(46, 204, 113) : RGB(255, 59, 59));
        FillRect(dc, &r, bg);
        RECT b = r; FrameRect(dc, &b, red); InflateRect(&b, -1, -1); FrameRect(dc, &b, red);
        HGDIOBJ ob = SelectObject(dc, red); HGDIOBJ op = SelectObject(dc, GetStockObject(NULL_PEN));
        if (g_ov_mode == 1 && (GetTickCount() / 500) % 2 == 0) Ellipse(dc, 16, r.bottom / 2 - 8, 32, r.bottom / 2 + 8);   /* miltillovchi nuqta */
        SelectObject(dc, op); SelectObject(dc, ob);
        HFONT f = CreateFontW(22, 0, 0, 0, FW_BOLD, 0, 0, 0, DEFAULT_CHARSET, 0, 0, CLEARTYPE_QUALITY, 0, L"Segoe UI");
        HGDIOBJ of = SelectObject(dc, f);
        SetBkMode(dc, TRANSPARENT); SetTextColor(dc, RGB(255, 255, 255));
        BOOL ru = !strcmp(g_lang, "ru");
        wchar_t t[160];
        if (g_ov_mode == 1) {
            DWORD s = (GetTickCount() - g_ov_t0) / 1000;
            _snwprintf(t, 160, ru ? L"REC  %02lu:%02lu   \u00b7   F10 \u2014 \u0441\u0442\u043e\u043f" : L"REC  %02lu:%02lu   \u00b7   F10 \u2014 to\u2018xtatish", s / 60, s % 60);
        } else if (g_ov_mode == 4) lstrcpynW(t, ru ? L"\u2713  \u041a\u043b\u0438\u043f \u0441\u043e\u0445\u0440\u0430\u043d\u0451\u043d \u2014 \u043f\u043e\u0441\u043b\u0435\u0434\u043d\u0438\u0435 30 \u0441" : L"\u2713  Klip saqlandi \u2014 oxirgi 30 soniya", 160);
        else if (g_ov_mode == 5) lstrcpynW(t, ru ? L"F9: \u0432\u043a\u043b\u044e\u0447\u0438\u0442\u0435 \u00ab\u041f\u043e\u0441\u043b\u0435\u0434\u043d\u0438\u0435 30 \u0441\u0435\u043a\u0443\u043d\u0434\u00bb \u0432 \u043c\u0435\u043d\u044e \u2192 \u0414\u0435\u043c\u043e" : L"F9: menyu \u2192 Demo \u2192 \u00abOxirgi 30 soniya\u00bb ni yoqing", 160);
        else if (g_ov_mode == 7) lstrcpynW(t, ru ? L"F9 \u043d\u0435 \u0440\u0430\u0431\u043e\u0442\u0430\u0435\u0442 \u043d\u0430 \u044d\u0442\u043e\u043c \u041f\u041a (\u0432\u0438\u0434\u0435\u043e\u043a\u0430\u0440\u0442\u0430) \u2014 \u0437\u0430\u043f\u0438\u0441\u044b\u0432\u0430\u0439\u0442\u0435 F10" : L"F9 bu kompyuterda ishlamaydi (videokarta) \u2014 F10 bilan yozing", 160);
        else if (g_ov_mode == 8) lstrcpynW(t, ru ? L"F9 \u0435\u0449\u0451 \u0433\u043e\u0442\u043e\u0432\u0438\u0442\u0441\u044f \u2014 \u043d\u0430\u0436\u043c\u0438\u0442\u0435 \u0447\u0435\u0440\u0435\u0437 \u043f\u0430\u0440\u0443 \u0441\u0435\u043a\u0443\u043d\u0434" : L"F9 hali tayyorlanmoqda \u2014 birozdan keyin bosing", 160);
        else if (g_ov_mode == 9) lstrcpynW(t, ru ? L"\u2713  \u041a\u043b\u0438\u043f \u043e\u043f\u0443\u0431\u043b\u0438\u043a\u043e\u0432\u0430\u043d" : L"\u2713  Klip saytga joylandi", 160);
        else if (g_ov_mode == 10) lstrcpynW(t, ru ? L"\u2716  \u041a\u043b\u0438\u043f \u043d\u0435 \u0437\u0430\u0433\u0440\u0443\u0437\u0438\u043b\u0441\u044f" : L"\u2716  Klip yuklanmadi", 160);
        else if (g_ov_mode == 6) lstrcpynW(t, ru ? L"\u2713  \u0412\u0438\u0434\u0435\u043e \u043e\u0431\u0440\u0435\u0437\u0430\u043d\u043e" : L"\u2713  Video kesildi", 160);
        else if (g_ov_mode == 2) lstrcpynW(t, ru ? L"\u2713  \u0412\u0438\u0434\u0435\u043e \u0441\u043e\u0445\u0440\u0430\u043d\u0435\u043d\u043e" : L"\u2713  Video saqlandi", 160);
        else lstrcpynW(t, ru ? L"\u2716  \u0412\u0438\u0434\u0435\u043e \u043d\u0435 \u0437\u0430\u043f\u0438\u0441\u0430\u043b\u043e\u0441\u044c" : L"\u2716  Video yozilmadi", 160);
        t[159] = 0;
        RECT tr = r; tr.left = g_ov_mode == 1 ? 42 : 18;
        DrawTextW(dc, t, -1, &tr, DT_SINGLELINE | DT_VCENTER | DT_LEFT | DT_NOPREFIX);
        SelectObject(dc, of); DeleteObject(f); DeleteObject(bg); DeleteObject(red);
        EndPaint(h, &ps);
        return 0;
    }
    if (m == WM_TIMER) {
        if (w == 1) InvalidateRect(h, NULL, FALSE);                                   /* vaqt va nuqta */
        if (w == 2) { KillTimer(h, 2); ShowWindow(h, SW_HIDE); if (g_ov_mode != 1) KillTimer(h, 1); }
        return 0;
    }
    if (m == WM_NCHITTEST) return HTTRANSPARENT;
    return DefWindowProcW(h, m, w, l);
}

static void ov_show(int mode)
{
    if (!g_ov) {
        WNDCLASSW wc = { 0 }; wc.lpfnWndProc = ov_proc; wc.hInstance = GetModuleHandleW(NULL); wc.lpszClassName = L"XCRecOverlay"; wc.hCursor = LoadCursor(NULL, IDC_ARROW);
        RegisterClassW(&wc);
        g_ov = CreateWindowExW(WS_EX_TOPMOST | WS_EX_TOOLWINDOW | WS_EX_NOACTIVATE | WS_EX_LAYERED | WS_EX_TRANSPARENT, wc.lpszClassName, L"", WS_POPUP,
                               0, 0, 10, 10, NULL, NULL, wc.hInstance, NULL);
        if (!g_ov) return;
        SetLayeredWindowAttributes(g_ov, 0, 235, LWA_ALPHA);
        typedef BOOL (WINAPI *t_SWDA)(HWND, DWORD);
        t_SWDA swda = (t_SWDA)GetProcAddress(GetModuleHandleW(L"user32.dll"), "SetWindowDisplayAffinity");
        g_ov_excl = swda && swda(g_ov, 0x11 /* WDA_EXCLUDEFROMCAPTURE */);
    }
    g_ov_mode = mode;
    if (mode == 1) g_ov_t0 = GetTickCount();
    /* o'yin turgan monitorning tepasida, o'rtada */
    MONITORINFO mi = { sizeof(mi) };
    HMONITOR mon = MonitorFromWindow(g_rec_wnd ? g_rec_wnd : GetForegroundWindow(), MONITOR_DEFAULTTOPRIMARY);
    GetMonitorInfoW(mon, &mi);
    int W = mode == 1 ? 380 : mode == 4 ? 440 : mode == 5 || mode == 7 || mode == 8 ? 600 : 330, H = 46;
    int x = (mi.rcMonitor.left + mi.rcMonitor.right - W) / 2, y = mi.rcMonitor.top + 28;
    SetWindowRgn(g_ov, CreateRoundRectRgn(0, 0, W + 1, H + 1, 12, 12), FALSE);
    SetWindowPos(g_ov, HWND_TOPMOST, x, y, W, H, SWP_NOACTIVATE | SWP_SHOWWINDOW);
    InvalidateRect(g_ov, NULL, TRUE);
    KillTimer(g_ov, 2);
    if (mode == 1) { SetTimer(g_ov, 1, 500, NULL); if (!g_ov_excl) SetTimer(g_ov, 2, 3000, NULL); }   /* videoga tushadigan bo'lsa - qisqa */
    else { KillTimer(g_ov, 1); SetTimer(g_ov, 2, 3500, NULL); }
}

static void ov_close(void)
{
    if (g_ov) { DestroyWindow(g_ov); g_ov = NULL; }
    g_ov_mode = 0;
}

static DWORD g_hk_tid = 0, g_game_pid = 0;

/* yozishni boshlash: videokarta yo'li (gpu_only bo'lsa - faqat shu), bo'lmasa protsessor yo'li; birinchi kadr yoziladi */
static BOOL rec_begin(Cap *c, Aud *a, Enc *e, const wchar_t *path, IMFDXGIDeviceManager **mgr, BOOL gpu_only)
{
    UINT tok = 0;
    if ((g_vq || gpu_only) && rf.MFCreateDXGIDeviceManager && rf.MFCreateDXGISurfaceBuffer && cap_open(c, g_rec_wnd, TRUE)
        && SUCCEEDED(rf.MFCreateDXGIDeviceManager(&tok, mgr)) && SUCCEEDED(IMFDXGIDeviceManager_ResetDevice(*mgr, (IUnknown *)c->dev, tok))
        && enc_open(e, path, c, a, TRUE, *mgr)) {
        cap_grab(c, 200);
        if (c->gtex && enc_frame(e, c, 0, 10000000 / c->fps)) return TRUE;
    }
    if (e->w) { IMFSinkWriter_Finalize(e->w); SREL(e->w); }
    DeleteFileW(path);
    cap_close(c); SREL(*mgr);
    if (gpu_only) return FALSE;                /* F9 buferi butun o'yin davomida ishlaydi - protsessor orqali kadr nusxalash FPS ni tushiradi */
    if (!cap_open(c, g_rec_wnd, FALSE)) return FALSE;
    BOOL hw = TRUE;
    if (!enc_open(e, path, c, a, TRUE, NULL)) { hw = FALSE; if (!enc_open(e, path, c, a, FALSE, NULL)) { cap_close(c); return FALSE; } }
    cap_grab(c, 200);
    if (enc_frame(e, c, 0, 10000000 / c->fps)) return TRUE;
    IMFSinkWriter_Finalize(e->w); SREL(e->w); DeleteFileW(path);
    if (!hw) { cap_close(c); return FALSE; }
    return enc_open(e, path, c, a, FALSE, NULL) && enc_frame(e, c, 0, 10000000 / c->fps);
}

/* siqgich ochilguncha to'plangan ovozni tashlaymiz - aks holda ovoz tasvirdan oldinda bo'ladi */
static void aud_drain(Aud *a)
{
    UINT32 n = 0;
    for (; a->cc && SUCCEEDED(IAudioCaptureClient_GetNextPacketSize(a->cc, &n)) && n; ) {
        BYTE *d; UINT32 fr; DWORD fl;
        if (FAILED(IAudioCaptureClient_GetBuffer(a->cc, &d, &fr, &fl, NULL, NULL))) break;
        IAudioCaptureClient_ReleaseBuffer(a->cc, fr);
    }
    if (a->mcc) { mic_pump(a); a->mcount = 0; }
}

/* Videolar\X CLIENT\xc_YYYYMMDD_HHMMSS.mp4 (shu soniyada fayl bo'lsa - keyingi soniya) */
static BOOL vid_newpath(wchar_t *path)
{
    wchar_t dir[MAX_PATH];
    if (!vid_dir(dir)) return FALSE;
    for (int i = 0; i < 5; i++) {
        SYSTEMTIME st; GetLocalTime(&st);
        _snwprintf(path, MAX_PATH, L"%s\\xc_%04u%02u%02u_%02u%02u%02u.mp4", dir, st.wYear, st.wMonth, st.wDay, st.wHour, st.wMinute, st.wSecond);
        path[MAX_PATH - 1] = 0;
        if (GetFileAttributesW(path) == INVALID_FILE_ATTRIBUTES) return TRUE;
        Sleep(1000);
    }
    return FALSE;
}

/* menyudagi "Videolarim" ro'yxatiga */
static void vthumb_start(DWORD delay);   /* xc_edit.c: menyudagi jonli ko'rinish */
static void vid_report(const wchar_t *path, unsigned sec)
{
    WIN32_FILE_ATTRIBUTE_DATA fa; char url[300], nm[24] = "";
    const wchar_t *b = wcsrchr(path, L'\\');
    if (b) WideCharToMultiByte(CP_UTF8, 0, b + 1, 18, nm, 19, NULL, NULL);
    nm[18] = 0;
    ULONGLONG mb = GetFileAttributesExW(path, GetFileExInfoStandard, &fa) ? ((((ULONGLONG)fa.nFileSizeHigh << 32) | fa.nFileSizeLow) + 524288) / 1048576 : 0;
    if (!vid_name_ok(nm)) return;
    _snprintf(url, sizeof(url), XC_SITE "xc_api.php?a=vadd&d=%s&n=%s&mb=%u&sec=%u&q=%s", g_id, nm, (unsigned)mb, sec, g_vq == 2 ? "hi" : g_vq ? "mid" : "low");
    url[sizeof(url) - 1] = 0;
    free(http_get(url, NULL));
    /* jonli ko'rinish (8 kadr) o'yin yopilgach yasaladi - o'yin paytida videoni ochish qotishga sabab bo'lardi */
}

/* ---- "oxirgi 30 soniya" buferi: o'yin davomida videokartada 10 soniyalik bo'laklar (vaqtinchalik papkada, eng ko'pi 6 ta).
 *      F9 (yoki menyudagi avtomatik klip) - oxirgi bo'laklar qayta siqilmasdan bitta MP4 ga. F10 bosilganda bufer to'xtaydi. ---- */
#define BUF_SEGS 6
#define BUF_SEG_SEC 10
#define CLIP_SEC 30
static volatile LONG g_buf_run = 0, g_clip_req = 0, g_clip_busy = 0;
static HANDLE g_buf_th = NULL;
static BOOL g_buf_want = FALSE;
static wchar_t g_buf_dir[MAX_PATH] = L"";

typedef struct { wchar_t src[BUF_SEGS][MAX_PATH]; int n; } ClipJob;
static DWORD WINAPI clip_thread(LPVOID p)
{
    ClipJob *j = (ClipJob *)p;
    wchar_t out[MAX_PATH]; const wchar_t *v[BUF_SEGS]; LONGLONG dur = 0; BOOL ok = FALSE;
    CoInitializeEx(NULL, COINIT_MULTITHREADED);
    if (SUCCEEDED(rf.MFStartup(0x00020070, 0))) {
        for (int i = 0; i < j->n; i++) v[i] = j->src[i];
        if (vid_newpath(out)) ok = remux(v, j->n, out, 0, 0, &dur);
        rf.MFShutdown();
    }
    if (ok) { vid_report(out, (unsigned)(dur / 10000000)); lstrcpynW(g_rec_last, out, MAX_PATH); g_rec_saved++; PostThreadMessageW(g_hk_tid, WM_REC_STATE, 4, 0); rec_beep(0); }
    else { PostThreadMessageW(g_hk_tid, WM_REC_STATE, 3, 0); rec_beep(-1); }
    CoUninitialize();
    free(j);
    InterlockedDecrement(&g_clip_busy);
    return 0;
}

static DWORD WINAPI buf_thread(LPVOID unused)
{
    (void)unused;
    Cap c; Aud a; Enc e;
    ZeroMemory(&c, sizeof(c)); ZeroMemory(&a, sizeof(a)); ZeroMemory(&e, sizeof(e));
    IMFDXGIDeviceManager *mgr = NULL;
    wchar_t seg[BUF_SEGS][MAX_PATH]; LONGLONG sdur[BUF_SEGS]; BOOL sok[BUF_SEGS];
    int ci = 0; BOOL mf = FALSE, restart = FALSE;
    ZeroMemory(sdur, sizeof(sdur)); ZeroMemory(sok, sizeof(sok));
    CoInitializeEx(NULL, COINIT_MULTITHREADED);
    if (!rec_load() || FAILED(rf.MFStartup(0x00020070, 0))) { g_buf_want = FALSE; g_buf_fail = 99; goto done; }   /* Media Foundation yo'q (Windows N) */
    mf = TRUE;
    if (!GetTempPathW(MAX_PATH - 20, g_buf_dir)) goto done;
    wcscat(g_buf_dir, L"XClientBuf");
    CreateDirectoryW(g_buf_dir, NULL);
    for (int i = 0; i < BUF_SEGS; i++) { _snwprintf(seg[i], MAX_PATH, L"%s\\s%d.mp4", g_buf_dir, i); seg[i][MAX_PATH - 1] = 0; }
    aud_open(&a);
    if (g_mic) mic_open(&a);
    if (!rec_begin(&c, &a, &e, seg[0], &mgr, TRUE)) {   /* videokarta siqgichi yo'q yoki o'yin hali to'liq ochilmagan - birozdan keyin yana */
        g_buf_fail++;                                    /* o'yin uzoq yuklansa ham - urinishda davom etamiz (oraliq uzayadi) */
        PostThreadMessageW(g_hk_tid, WM_REC_STATE, 102, 0);
        goto done;
    }
    g_buf_fail = 0;
    aud_drain(&a);
    LARGE_INTEGER f, t0, now;
    QueryPerformanceFrequency(&f); QueryPerformanceCounter(&t0);
    const LONGLONG fdur = 10000000 / c.fps;
    ULONGLONG k = 1;
    while (g_buf_run) {
        QueryPerformanceCounter(&now);
        ULONGLONG el = (ULONGLONG)((now.QuadPart - t0.QuadPart) * 10000000.0 / f.QuadPart);
        LONG clip = InterlockedExchange(&g_clip_req, 0);
        if (clip || el >= (ULONGLONG)BUF_SEG_SEC * 10000000ULL) {
            BOOL fin = SUCCEEDED(IMFSinkWriter_Finalize(e.w)); SREL(e.w);
            sdur[ci] = (LONGLONG)(k * fdur); sok[ci] = fin;
            if (clip) {                                    /* oxirgi ~30 soniya: eng yangi bo'lakdan orqaga */
                int idx[BUF_SEGS], m = 0; LONGLONG tot = 0;
                for (int b = 0; b < BUF_SEGS && tot < (LONGLONG)CLIP_SEC * 10000000; b++) {
                    int s2 = (ci - b + BUF_SEGS) % BUF_SEGS;
                    if (!sok[s2]) break;
                    idx[m++] = s2; tot += sdur[s2];
                }
                ClipJob *j = m ? (ClipJob *)calloc(1, sizeof(ClipJob)) : NULL;
                if (j) {
                    for (int q = 0; q < m; q++) lstrcpynW(j->src[q], seg[idx[m - 1 - q]], MAX_PATH);
                    j->n = m;
                    InterlockedIncrement(&g_clip_busy);
                    HANDLE th = CreateThread(NULL, 0, clip_thread, j, 0, NULL);
                    if (th) CloseHandle(th); else { InterlockedDecrement(&g_clip_busy); free(j); }
                }
            }
            ci = (ci + 1) % BUF_SEGS; sok[ci] = FALSE;
            if (!enc_open(&e, seg[ci], &c, &a, TRUE, mgr) || !enc_frame(&e, &c, 0, fdur)) break;
            QueryPerformanceCounter(&t0); k = 1; a.written = 0;
            continue;
        }
        if (el >= k * fdur) {
            cap_grab(&c, 0);
            if (c.sizechg) { restart = TRUE; break; }       /* o'yin o'lchamini almashtirdi - qaytadan */
            if (el > (k + c.fps) * fdur) k = el / fdur;
            if (!enc_frame(&e, &c, (LONGLONG)(k * fdur), fdur)) { restart = TRUE; break; }
            k++;
        }
        if (a.cc) aud_pump(&a, &e, el * a.out_rate / 10000000ULL);
        QueryPerformanceCounter(&now);
        el = (ULONGLONG)((now.QuadPart - t0.QuadPart) * 10000000.0 / f.QuadPart);
        if (k * fdur > el + 20000) Sleep((DWORD)((k * fdur - el) / 10000 > 15 ? 15 : (k * fdur - el) / 10000));
    }
done:
    if (e.w) { IMFSinkWriter_Finalize(e.w); SREL(e.w); }
    SREL(mgr);
    aud_close(&a); cap_close(&c);
    if (mf) rf.MFShutdown();
    CoUninitialize();
    InterlockedExchange(&g_buf_run, 0);
    if (restart && g_buf_want) PostThreadMessageW(g_hk_tid, WM_REC_STATE, 101, 0);
    return 0;
}

static void buf_start(void)
{
    if (!g_buf_want || g_buf_run || g_rec_run) return;
    if (g_buf_th) { if (WaitForSingleObject(g_buf_th, 0) != WAIT_OBJECT_0) return; CloseHandle(g_buf_th); g_buf_th = NULL; }
    InterlockedExchange(&g_buf_run, 1);
    g_buf_th = CreateThread(NULL, 0, buf_thread, NULL, 0, NULL);
    if (!g_buf_th) InterlockedExchange(&g_buf_run, 0);
}

static void buf_stop(void)
{
    InterlockedExchange(&g_buf_run, 0);
    if (g_buf_th) { WaitForSingleObject(g_buf_th, 8000); CloseHandle(g_buf_th); g_buf_th = NULL; }
}

/* ---- F10: to'liq yozish (bufer shu vaqtda to'xtaydi, keyin yana ishga tushadi) ---- */
/* ---- video formati (menyu > Demo): yozish tugagach asl videoni tanlangan ko'rinishga o'tkazadi.
 * 1 oddiy 4:3 va 2 keng 16:9 - butun kadr shu o'lchamga cho'ziladi/siqiladi (4:3 cho'zib o'ynaganlar uchun asl proporsiya qaytadi);
 * 3 tik 9:16 (720x1280) va 4 kvadrat 1:1 (1072x1072) - markazdan kesiladi (Reels/TikTok/Shorts, Instagram post).
 * O'quvchi (MF, Windows 8+) NV12 ni kerakli o'lchamda beradi, kesish - NV12 qatorlarini nusxalash. Xato bo'lsa asl video qoladi */
static BOOL vid_reformat(const wchar_t *src, int fmt)
{
    if (fmt < 1 || fmt > 4 || !rf.MFCreateSourceReaderFromURL) return FALSE;
    wchar_t dst[MAX_PATH + 16]; _snwprintf(dst, MAX_PATH + 16, L"%s.fmt.mp4", src); dst[MAX_PATH + 15] = 0;
    IMFAttributes *ra = NULL, *wa = NULL; IMFSourceReader *r = NULL; IMFSinkWriter *w = NULL;
    IMFMediaType *nv = NULL, *ov = NULL, *iv = NULL, *oa = NULL, *ia = NULL, *wi = NULL;
    BOOL ok = FALSE, began = FALSE, haveA = FALSE; DWORD sv = 0, sa = 0;
    CoInitializeEx(NULL, COINIT_MULTITHREADED);
    BOOL mf = SUCCEEDED(rf.MFStartup(0x00020070, 0));
    if (!mf || FAILED(rf.MFCreateAttributes(&ra, 1))) goto done;
    IMFAttributes_SetUINT32(ra, &MF_SOURCE_READER_ENABLE_ADVANCED_VIDEO_PROCESSING, TRUE);
    if (FAILED(rf.MFCreateSourceReaderFromURL(src, ra, &r))) goto done;
    UINT64 fs = 0, fr = 0;
    if (FAILED(IMFSourceReader_GetNativeMediaType(r, MF_SOURCE_READER_FIRST_VIDEO_STREAM, 0, &nv))) goto done;
    IMFMediaType_GetUINT64(nv, &MF_MT_FRAME_SIZE, &fs); IMFMediaType_GetUINT64(nv, &MF_MT_FRAME_RATE, &fr);
    UINT32 sw = (UINT32)(fs >> 32), sh = (UINT32)fs, fn = (UINT32)(fr >> 32), fd = (UINT32)fr;
    if (sw < 64 || sh < 64) goto done;
    if (!fn || !fd) { fn = 30; fd = 1; }
    /* fw x fh - o'quvchi beradigan o'lcham, tw x th - natija, (x0,y0) - kesish boshi */
    UINT32 fw, fh, tw, th, x0 = 0, y0 = 0, base = sh > 1080 ? 1080 : sh & ~15u;
    if (fmt == 1) { th = base & ~1u; tw = (th * 4 / 3) & ~1u; fw = tw; fh = th; }
    else if (fmt == 2) { th = base & ~1u; tw = (th * 16 / 9) & ~1u; fw = tw; fh = th; }
    else {
        if (fmt == 3) { tw = 720; th = 1280; } else { tw = 1072; th = 1072; }
        fh = th; fw = ((UINT32)((double)sw * fh / sh + 15)) & ~15u;
        if (fw < tw) { fw = (tw + 15) & ~15u; }
        x0 = ((fw - tw) / 2) & ~1u; y0 = 0;
    }
    if (FAILED(rf.MFCreateMediaType(&iv))) goto done;
    IMFMediaType_SetGUID(iv, &MF_MT_MAJOR_TYPE, &MFMediaType_Video); IMFMediaType_SetGUID(iv, &MF_MT_SUBTYPE, &MFVideoFormat_NV12);
    IMFMediaType_SetUINT64(iv, &MF_MT_FRAME_SIZE, ((UINT64)fw << 32) | fh);
    {   /* MF proporsiyani saqlab qora chiziq qo'shadi - "piksel nisbati"ni shunday beramizki, kadr to'liq to'lsin (cho'zish/siqish) */
        UINT64 pn = (UINT64)sw * fh, pd = (UINT64)sh * fw, a2 = pn, b2 = pd;
        while (b2) { UINT64 t2 = a2 % b2; a2 = b2; b2 = t2; }
        if (a2) { pn /= a2; pd /= a2; }
        while (pn > 0xFFFF || pd > 0xFFFF) { pn >>= 1; pd >>= 1; }
        if (!pn) pn = 1; if (!pd) pd = 1;
        IMFMediaType_SetUINT64(iv, &MF_MT_PIXEL_ASPECT_RATIO, (pn << 32) | pd);
    }
    if (FAILED(IMFSourceReader_SetCurrentMediaType(r, MF_SOURCE_READER_FIRST_VIDEO_STREAM, NULL, iv))) goto done;
    if (FAILED(rf.MFCreateAttributes(&wa, 2))) goto done;
    IMFAttributes_SetGUID(wa, &MF_TRANSCODE_CONTAINERTYPE, &MFTranscodeContainerType_MPEG4);
    IMFAttributes_SetUINT32(wa, &MF_READWRITE_ENABLE_HARDWARE_TRANSFORMS, TRUE);
    if (FAILED(rf.MFCreateSinkWriterFromURL(dst, NULL, wa, &w))) goto done;
    double fps = (double)fn / fd, bps = (double)tw * th * fps * 0.14;
    if (bps < 3000000) bps = 3000000; if (bps > 12000000) bps = 12000000;
    if (FAILED(rf.MFCreateMediaType(&ov))) goto done;
    IMFMediaType_SetGUID(ov, &MF_MT_MAJOR_TYPE, &MFMediaType_Video); IMFMediaType_SetGUID(ov, &MF_MT_SUBTYPE, &MFVideoFormat_H264);
    IMFMediaType_SetUINT32(ov, &MF_MT_AVG_BITRATE, (UINT32)bps);
    IMFMediaType_SetUINT32(ov, &MF_MT_INTERLACE_MODE, MFVideoInterlace_Progressive);
    IMFMediaType_SetUINT32(ov, &MF_MT_MPEG2_PROFILE, 77);
    IMFMediaType_SetUINT64(ov, &MF_MT_FRAME_SIZE, ((UINT64)tw << 32) | th);
    IMFMediaType_SetUINT64(ov, &MF_MT_FRAME_RATE, ((UINT64)fn << 32) | fd);
    IMFMediaType_SetUINT64(ov, &MF_MT_PIXEL_ASPECT_RATIO, ((UINT64)1 << 32) | 1);
    if (FAILED(IMFSinkWriter_AddStream(w, ov, &sv))) goto done;
    if (FAILED(rf.MFCreateMediaType(&wi))) goto done;
    IMFMediaType_SetGUID(wi, &MF_MT_MAJOR_TYPE, &MFMediaType_Video); IMFMediaType_SetGUID(wi, &MF_MT_SUBTYPE, &MFVideoFormat_NV12);
    IMFMediaType_SetUINT32(wi, &MF_MT_INTERLACE_MODE, MFVideoInterlace_Progressive);
    IMFMediaType_SetUINT64(wi, &MF_MT_FRAME_SIZE, ((UINT64)tw << 32) | th);
    IMFMediaType_SetUINT64(wi, &MF_MT_FRAME_RATE, ((UINT64)fn << 32) | fd);
    IMFMediaType_SetUINT64(wi, &MF_MT_PIXEL_ASPECT_RATIO, ((UINT64)1 << 32) | 1);
    if (FAILED(IMFSinkWriter_SetInputMediaType(w, sv, wi, NULL))) goto done;
    if (SUCCEEDED(rf.MFCreateMediaType(&ia))) {   /* ovoz: PCM -> AAC 128 kbit */
        IMFMediaType_SetGUID(ia, &MF_MT_MAJOR_TYPE, &MFMediaType_Audio); IMFMediaType_SetGUID(ia, &MF_MT_SUBTYPE, &MFAudioFormat_PCM);
        IMFMediaType_SetUINT32(ia, &MF_MT_AUDIO_BITS_PER_SAMPLE, 16);
        IMFMediaType *ca = NULL; UINT32 ch = 0, sr = 0;
        if (SUCCEEDED(IMFSourceReader_SetCurrentMediaType(r, MF_SOURCE_READER_FIRST_AUDIO_STREAM, NULL, ia))
            && SUCCEEDED(IMFSourceReader_GetCurrentMediaType(r, MF_SOURCE_READER_FIRST_AUDIO_STREAM, &ca))
            && SUCCEEDED(IMFMediaType_GetUINT32(ca, &MF_MT_AUDIO_NUM_CHANNELS, &ch)) && SUCCEEDED(IMFMediaType_GetUINT32(ca, &MF_MT_AUDIO_SAMPLES_PER_SECOND, &sr))
            && (sr == 44100 || sr == 48000) && ch >= 1 && ch <= 2 && SUCCEEDED(rf.MFCreateMediaType(&oa))) {
            IMFMediaType_SetGUID(oa, &MF_MT_MAJOR_TYPE, &MFMediaType_Audio); IMFMediaType_SetGUID(oa, &MF_MT_SUBTYPE, &MFAudioFormat_AAC);
            IMFMediaType_SetUINT32(oa, &MF_MT_AUDIO_BITS_PER_SAMPLE, 16); IMFMediaType_SetUINT32(oa, &MF_MT_AUDIO_SAMPLES_PER_SECOND, sr);
            IMFMediaType_SetUINT32(oa, &MF_MT_AUDIO_NUM_CHANNELS, ch); IMFMediaType_SetUINT32(oa, &MF_MT_AUDIO_AVG_BYTES_PER_SECOND, 16000);
            haveA = SUCCEEDED(IMFSinkWriter_AddStream(w, oa, &sa)) && SUCCEEDED(IMFSinkWriter_SetInputMediaType(w, sa, ca, NULL));
        }
        SREL(ca);
    }
    IMFSourceReader_SetStreamSelection(r, MF_SOURCE_READER_ALL_STREAMS, FALSE);
    IMFSourceReader_SetStreamSelection(r, MF_SOURCE_READER_FIRST_VIDEO_STREAM, TRUE);
    if (haveA) IMFSourceReader_SetStreamSelection(r, MF_SOURCE_READER_FIRST_AUDIO_STREAM, TRUE);
    if (FAILED(IMFSinkWriter_BeginWriting(w))) goto done;
    began = TRUE;
    {
        BOOL vend = FALSE, aend = !haveA, wrote = FALSE, crop = fw != tw || fh != th;
        DWORD need = fw * fh * 3 / 2, outsz = tw * th * 3 / 2; LONGLONG t0 = -1;
        while (!vend || !aend) {
            DWORD idx = 0, fl = 0; LONGLONG ts = 0; IMFSample *smp = NULL;
            if (FAILED(IMFSourceReader_ReadSample(r, MF_SOURCE_READER_ANY_STREAM, 0, &idx, &fl, &ts, &smp))) break;
            BOOL isv = idx == (DWORD)MF_SOURCE_READER_FIRST_VIDEO_STREAM || !haveA;
            { IMFMediaType *mt = NULL; GUID mj; if (SUCCEEDED(IMFSourceReader_GetCurrentMediaType(r, idx, &mt))) { if (SUCCEEDED(IMFMediaType_GetGUID(mt, &MF_MT_MAJOR_TYPE, &mj))) isv = IsEqualGUID(&mj, &MFMediaType_Video); SREL(mt); } }
            if (fl & MF_SOURCE_READERF_ENDOFSTREAM) { if (isv) vend = TRUE; else aend = TRUE; }
            if (!smp) continue;
            if (t0 < 0) t0 = ts;
            LONGLONG nt = ts - t0; if (nt < 0) { SREL(smp); continue; }
            if (isv && crop) {   /* NV12 dan markaziy bo'lakni yangi namunaga ko'chiramiz */
                IMFMediaBuffer *ib = NULL, *ob = NULL; IMFSample *os = NULL; BYTE *ip = NULL, *op = NULL; DWORD il = 0; BOOL good = FALSE;
                if (SUCCEEDED(IMFSample_ConvertToContiguousBuffer(smp, &ib)) && SUCCEEDED(IMFMediaBuffer_Lock(ib, &ip, NULL, &il)) ) {
                    if (il >= need && SUCCEEDED(rf.MFCreateMemoryBuffer(outsz, &ob)) && SUCCEEDED(IMFMediaBuffer_Lock(ob, &op, NULL, NULL))) {
                        for (UINT32 y = 0; y < th; y++) memcpy(op + (size_t)y * tw, ip + (size_t)(y + y0) * fw + x0, tw);
                        const BYTE *uv = ip + (size_t)fw * fh; BYTE *ouv = op + (size_t)tw * th;
                        for (UINT32 y = 0; y < th / 2; y++) memcpy(ouv + (size_t)y * tw, uv + (size_t)(y + y0 / 2) * fw + x0, tw);
                        IMFMediaBuffer_Unlock(ob); IMFMediaBuffer_SetCurrentLength(ob, outsz); good = TRUE;
                    }
                    IMFMediaBuffer_Unlock(ib);
                }
                if (good && SUCCEEDED(rf.MFCreateSample(&os))) {
                    LONGLONG dd = 0; IMFSample_GetSampleDuration(smp, &dd);
                    IMFSample_AddBuffer(os, ob); IMFSample_SetSampleTime(os, nt); if (dd) IMFSample_SetSampleDuration(os, dd);
                    if (SUCCEEDED(IMFSinkWriter_WriteSample(w, sv, os))) wrote = TRUE;
                }
                SREL(os); SREL(ob); SREL(ib); SREL(smp);
                if (!good) break;                          /* kutilmagan bufer - asl video qoladi */
                continue;
            }
            IMFSample_SetSampleTime(smp, nt);
            if (SUCCEEDED(IMFSinkWriter_WriteSample(w, isv ? sv : sa, smp)) && isv) wrote = TRUE;
            SREL(smp);
        }
        ok = wrote && vend;
    }
done:
    if (began && FAILED(IMFSinkWriter_Finalize(w))) ok = FALSE;
    SREL(w); SREL(r); SREL(ra); SREL(wa); SREL(nv); SREL(ov); SREL(iv); SREL(oa); SREL(ia); SREL(wi);
    if (mf) rf.MFShutdown();
    CoUninitialize();
    if (ok) ok = DeleteFileW(src) && MoveFileW(dst, src);
    if (!ok) DeleteFileW(dst);
    return ok;
}

static DWORD WINAPI rec_thread(LPVOID unused)
{
    (void)unused;
    Cap c; Aud a; Enc e;
    ZeroMemory(&c, sizeof(c)); ZeroMemory(&a, sizeof(a)); ZeroMemory(&e, sizeof(e));
    wchar_t path[MAX_PATH] = L"";
    BOOL mf = FALSE, ok = FALSE;
    IMFDXGIDeviceManager *mgr = NULL;   /* videokarta yo'li: yozuvchi yopilguncha yashashi kerak */
    ULONGLONG k = 0;                   /* yozilgan kadrlar - davomiylik uchun */
    CoInitializeEx(NULL, COINIT_MULTITHREADED);
    if (!rec_load() || FAILED(rf.MFStartup(0x00020070 /* MF_VERSION */, 0))) goto done;
    mf = TRUE;
    rec_quality();
    if (!vid_newpath(path)) goto done;
    aud_open(&a);                       /* ovoz bo'lmasa ham video yoziladi */
    if (g_mic) mic_open(&a);
    /* 1) videokarta yo'li: kadr videokarta xotirasidan chiqmaydi - o'yin FPS iga ta'sir qilmaydi.
     * 2) bo'lmasa (eski videokarta/drayver, Windows 7, "Kichik" sifat) - protsessor yo'li: 30 kadr, kichraytirish bilan. */
    if (!rec_begin(&c, &a, &e, path, &mgr, FALSE)) goto done;
    rec_beep(1);                       /* ovoz signali videoga tushmasin - undan keyin to'plangan ovoz tashlanadi */
    aud_drain(&a);
    ok = TRUE;
    PostThreadMessageW(g_hk_tid, WM_REC_STATE, 1, 0);   /* ekranda REC */

    LARGE_INTEGER f, t0, now;
    QueryPerformanceFrequency(&f); QueryPerformanceCounter(&t0);
    const LONGLONG fdur = 10000000 / c.fps;
    k = 1;                             /* 0-kadr yuqorida yozildi */
    while (g_rec_run) {
        QueryPerformanceCounter(&now);
        ULONGLONG el = (ULONGLONG)((now.QuadPart - t0.QuadPart) * 10000000.0 / f.QuadPart);   /* 100 ns */
        if (el >= (ULONGLONG)REC_MAX_SEC * 10000000ULL) break;
        if (el >= k * fdur) {
            cap_grab(&c, 0);
            if (c.sizechg) break;                               /* o'yin o'lchami o'zgardi - shu joygacha saqlanadi */
            if (el > (k + c.fps) * fdur) k = el / fdur;         /* kompyuter qotib qolgan bo'lsa - kadrlarni to'plamasdan davom etamiz */
            if (!enc_frame(&e, &c, (LONGLONG)(k * fdur), fdur)) break;
            k++;
        }
        if (a.cc) aud_pump(&a, &e, el * a.out_rate / 10000000ULL);
        QueryPerformanceCounter(&now);
        el = (ULONGLONG)((now.QuadPart - t0.QuadPart) * 10000000.0 / f.QuadPart);
        if (k * fdur > el + 20000) Sleep((DWORD)((k * fdur - el) / 10000 > 15 ? 15 : (k * fdur - el) / 10000));
    }
done:
    if (e.w) { if (FAILED(IMFSinkWriter_Finalize(e.w))) ok = FALSE; SREL(e.w); }
    SREL(mgr);
    aud_close(&a); cap_close(&c);
    if (mf) rf.MFShutdown();
    CoUninitialize();
    InterlockedExchange(&g_rec_run, 0);
    if (ok && g_vfmt) vid_reformat(path, g_vfmt);   /* tanlangan format (4:3 / 16:9 / 9:16 / 1:1); bo'lmasa asl video qoladi */
    if (ok) { vid_report(path, (unsigned)(k / (c.fps ? c.fps : 30))); lstrcpynW(g_rec_last, path, MAX_PATH); g_rec_saved++; PostThreadMessageW(g_hk_tid, WM_REC_STATE, 2, 0); rec_beep(0); }
    else { if (path[0]) DeleteFileW(path); PostThreadMessageW(g_hk_tid, WM_REC_STATE, 3, 0); rec_beep(-1); }
    if (g_buf_want) PostThreadMessageW(g_hk_tid, WM_REC_STATE, 101, 0);   /* bufer qayta */
    return 0;
}

static void rec_toggle(HWND game)
{
    if (g_rec_run) { InterlockedExchange(&g_rec_run, 0); return; }        /* to'xtatish: oqim faylni yopib, ovoz beradi */
    if (g_rec_th) {
        if (WaitForSingleObject(g_rec_th, 0) != WAIT_OBJECT_0) return;    /* oldingi video hali yopilyapti */
        CloseHandle(g_rec_th); g_rec_th = NULL;
    }
    g_rec_wnd = game;
    buf_stop();                                                         /* bitta ekran - bitta yozuvchi */
    InterlockedExchange(&g_rec_run, 1);
    g_rec_th = CreateThread(NULL, 0, rec_thread, NULL, 0, NULL);
    if (!g_rec_th) InterlockedExchange(&g_rec_run, 0);
}

/* ---- F11: skrinshot - ekran tiniq (asl o'lchamda, DXGI - to'liq ekranda ham qora emas), JPEG 95% -> Rasmlar\X CLIENT\xc_YYYYMMDD_HHMMSS.jpg.
 * Oyna rejimida - faqat o'yin oynasi qismi. DXGI ishlamasa (Windows 7) - GDI nusxa */
int WINAPI GdipCreateBitmapFromScan0(INT w, INT h, INT stride, INT format, BYTE *scan0, void **bitmap);
typedef struct { GUID Guid; ULONG NumberOfValues; ULONG Type; void *Value; } XEncParam;
typedef struct { UINT Count; XEncParam Parameter[1]; } XEncParams;
static const GUID XC_ENC_QUALITY = { 0x1d5be4b5, 0xfa4a, 0x452d, { 0x9c, 0xdd, 0x5d, 0xb3, 0x51, 0x05, 0xe7, 0xeb } };
static volatile LONG g_shot_busy = 0, g_shot_saved = 0, g_shot_black = 0;
static BOOL shot_dir(wchar_t *dir)
{
    if (FAILED(SHGetFolderPathW(NULL, CSIDL_MYPICTURES | CSIDL_FLAG_CREATE, NULL, 0, dir))) return FALSE;
    wcscat(dir, L"\\X CLIENT"); CreateDirectoryW(dir, NULL);
    return TRUE;
}
static BOOL shot_save(BYTE *bgra, UINT w, UINT h, UINT stride, wchar_t *out)
{
    wchar_t dir[MAX_PATH]; SYSTEMTIME t; GetLocalTime(&t);
    if (!shot_dir(dir)) return FALSE;
    _snwprintf(out, MAX_PATH, L"%s\\xc_%04u%02u%02u_%02u%02u%02u.jpg", dir, t.wYear, t.wMonth, t.wDay, t.wHour, t.wMinute, t.wSecond); out[MAX_PATH - 1] = 0;
    for (int i = 2; GetFileAttributesW(out) != INVALID_FILE_ATTRIBUTES && i < 50; i++) {
        _snwprintf(out, MAX_PATH, L"%s\\xc_%04u%02u%02u_%02u%02u%02u_%d.jpg", dir, t.wYear, t.wMonth, t.wDay, t.wHour, t.wMinute, t.wSecond, i); out[MAX_PATH - 1] = 0; }
    ULONG_PTR tok = 0; XGdipStartupInput si = { 1, NULL, FALSE, FALSE };
    if (GdiplusStartup(&tok, &si, NULL) != 0) return FALSE;
    void *bmp = NULL; BOOL ok = FALSE;
    if (GdipCreateBitmapFromScan0((INT)w, (INT)h, (INT)stride, 0x00022009 /* PixelFormat32bppRGB */, bgra, &bmp) == 0 && bmp) {
        ULONG q = 95; XEncParams ep; ep.Count = 1; ep.Parameter[0].Guid = XC_ENC_QUALITY; ep.Parameter[0].NumberOfValues = 1; ep.Parameter[0].Type = 4; ep.Parameter[0].Value = &q;
        ok = GdipSaveImageToFile(bmp, out, &XC_JPEG, &ep) == 0;
        GdipDisposeImage(bmp);
    }
    GdiplusShutdown(tok);
    return ok;
}
/* GDI: ekran (yoki o'yin oynasi) nusxasi - oyna rejimi va eski Windows uchun */
static BOOL shot_gdi(HWND game, wchar_t *out)
{
    RECT r; POINT p0 = { 0, 0 };
    if (!game || !GetClientRect(game, &r) || !ClientToScreen(game, &p0)) { r.left = r.top = 0; r.right = GetSystemMetrics(SM_CXSCREEN); r.bottom = GetSystemMetrics(SM_CYSCREEN); }
    else OffsetRect(&r, p0.x, p0.y);
    int w = r.right - r.left, h = r.bottom - r.top;
    if (w < 64 || h < 64) return FALSE;
    HDC sdc = GetDC(NULL), mdc = CreateCompatibleDC(sdc);
    BITMAPINFO bi; ZeroMemory(&bi, sizeof(bi)); bi.bmiHeader.biSize = sizeof(bi.bmiHeader); bi.bmiHeader.biWidth = w; bi.bmiHeader.biHeight = -h; bi.bmiHeader.biPlanes = 1; bi.bmiHeader.biBitCount = 32;
    void *bits = NULL; HBITMAP hb = CreateDIBSection(sdc, &bi, DIB_RGB_COLORS, &bits, NULL, 0); BOOL ok = FALSE;
    if (hb && bits) { HGDIOBJ old = SelectObject(mdc, hb); BitBlt(mdc, 0, 0, w, h, sdc, r.left, r.top, SRCCOPY | CAPTUREBLT); SelectObject(mdc, old); GdiFlush();
        BOOL blank = TRUE;   /* eksklyuziv to'liq ekranda GDI ham qora oladi - qora rasm saqlanmaydi */
        for (int k = 0; k < w * h && blank; k += 997) if (((DWORD *)bits)[k] & 0xFFFFFF) blank = FALSE;
        if (!blank) ok = shot_save((BYTE *)bits, (UINT)w, (UINT)h, (UINT)w * 4, out); }
    if (hb) DeleteObject(hb);
    DeleteDC(mdc); ReleaseDC(NULL, sdc);
    return ok;
}
static void shot_report(const wchar_t *path);
static void shot_thumb_now(const wchar_t *path);
static BOOL sthumb_one(const wchar_t *dir, const wchar_t *wname);
static DWORD WINAPI shot_thread(LPVOID arg)
{
    HWND game = (HWND)arg; wchar_t out[MAX_PATH] = L""; BOOL ok = FALSE;
    CoInitializeEx(NULL, COINIT_MULTITHREADED);
    if (rec_load()) {
        Cap c; ZeroMemory(&c, sizeof(c));
        g_cap_full = 1;                                        /* asl o'lchamda, kichraytirmasdan */
        if (cap_open(&c, game, FALSE) && c.frame) {
            for (int i = 0; i < 6; i++) { cap_grab(&c, 60); Sleep(30); }   /* protsessor yo'li bir kadr kechikadi - bir necha marta olamiz */
            BYTE *f = c.frame; UINT w = c.tw, h = c.th, x0 = 0, y0 = 0;
            RECT r; POINT p0 = { 0, 0 };
            if (game && GetClientRect(game, &r) && ClientToScreen(game, &p0) && c.sw && c.sh) {   /* oyna rejimi - faqat o'yin qismi */
                double kx = (double)c.tw / c.sw, ky = (double)c.th / c.sh;
                int ax = (int)(p0.x * kx), ay = (int)(p0.y * ky), aw = (int)((r.right - r.left) * kx), ah = (int)((r.bottom - r.top) * ky);
                if (ax >= 0 && ay >= 0 && aw >= 64 && ah >= 64 && ax + aw <= (int)c.tw && ay + ah <= (int)c.th) { x0 = ax; y0 = ay; w = aw; h = ah; }
            }
            BOOL blank = TRUE;   /* butunlay qora kadr - DXGI ushlay olmadi */
            for (UINT k = 0; k < c.tw * c.th && blank; k += 997) if (((DWORD *)c.frame)[k] & 0xFFFFFF) blank = FALSE;
            if (!blank) ok = shot_save(f + ((size_t)y0 * c.tw + x0) * 4, w, h, c.tw * 4, out);
        }
        cap_close(&c); g_cap_full = 0;
    }
    if (!ok) ok = shot_gdi(game, out);
    CoUninitialize();
    if (ok) { InterlockedIncrement(&g_shot_saved); Beep(1800, 35); Sleep(40); Beep(2200, 35); shot_report(out); shot_thumb_now(out); }   /* menyudagi "Skrinshotlar" - ro'yxat va kichik rasm */
    else { Beep(400, 120); Sleep(60); Beep(400, 120); InterlockedExchange(&g_shot_black, 1); }   /* ikki past ovoz: olinmadi (to'liq ekran) - menyu sababini aytadi */
    InterlockedExchange(&g_shot_busy, 0);
    return 0;
}
static void shot_take(HWND game)
{
    if (InterlockedExchange(&g_shot_busy, 1)) return;
    HANDLE th = CreateThread(NULL, 0, shot_thread, game, 0, NULL);
    if (th) CloseHandle(th); else InterlockedExchange(&g_shot_busy, 0);
}
/* skrinshot nomi: xc_YYYYMMDD_HHMMSS yoki shu soniyada bir nechta bo'lsa xc_..._2 */
static BOOL shot_name_ok(const char *n)
{
    size_t L = strlen(n); char b[20];
    if (L < 18 || L > 21) return FALSE;
    lstrcpynA(b, n, 19);
    if (!vid_name_ok(b)) return FALSE;
    if (L == 18) return TRUE;
    if (n[18] != '_' || L == 19) return FALSE;
    for (size_t i = 19; i < L; i++) if (n[i] < '0' || n[i] > '9') return FALSE;
    return TRUE;
}
/* "&sl=xc_20261109_213045~850,..." - Rasmlar\X CLIENT dagi eng yangi 48 ta skrinshot (nom~KB) - menyudagi "Skrinshotlar" */
typedef struct { char n[24]; ULONGLONG t; unsigned kb; } ShotF;
static int shot_cmp(const void *a, const void *b) { ULONGLONG x = ((const ShotF *)a)->t, y = ((const ShotF *)b)->t; return x < y ? 1 : x > y ? -1 : 0; }
static void shot_list(char *out, size_t cap)
{
    wchar_t dir[MAX_PATH], pat[MAX_PATH];
    lstrcpynA(out, "&sl=", (int)cap);
    if (!shot_dir(dir)) return;
    _snwprintf(pat, MAX_PATH, L"%s\\xc_*.jpg", dir); pat[MAX_PATH - 1] = 0;
    ShotF *l = (ShotF *)malloc(sizeof(ShotF) * 1000); int n = 0;
    if (!l) return;
    WIN32_FIND_DATAW fd;
    HANDLE h = FindFirstFileW(pat, &fd);
    if (h != INVALID_HANDLE_VALUE) {
        do {
            size_t L = wcslen(fd.cFileName);
            if ((fd.dwFileAttributes & FILE_ATTRIBUTE_DIRECTORY) || L < 22 || L > 25 || n >= 1000) continue;
            WideCharToMultiByte(CP_UTF8, 0, fd.cFileName, (int)(L - 4), l[n].n, 23, NULL, NULL); l[n].n[L - 4] = 0;   /* .jpg siz */
            if (!shot_name_ok(l[n].n)) continue;
            l[n].t = ((ULONGLONG)fd.ftLastWriteTime.dwHighDateTime << 32) | fd.ftLastWriteTime.dwLowDateTime;
            l[n].kb = (unsigned)(((((ULONGLONG)fd.nFileSizeHigh << 32) | fd.nFileSizeLow) + 512) / 1024);
            n++;
        } while (FindNextFileW(h, &fd));
        FindClose(h);
    }
    qsort(l, n, sizeof(ShotF), shot_cmp);
    size_t len = strlen(out);
    for (int i = 0; i < n && i < 48; i++) {
        if (len + 36 >= cap) break;
        len += _snprintf(out + len, cap - len, "%s%s~%u", i ? "," : "", l[i].n, l[i].kb);
    }
    out[cap - 1] = 0;
    free(l);
}
/* kichik rasm (320 px) saytga - menyuda ko'rinishi uchun. Yuborilganlar Rasmlar\X CLIENT\.thumbs da belgilanadi.
 * GDI+ ishga tushirilgan bo'lishi kerak */
static char *share_post(const char *path, const void *data, DWORD len);
static BOOL sthumb_one(const wchar_t *dir, const wchar_t *wname)
{
    wchar_t td[MAX_PATH], jp[MAX_PATH], mk[MAX_PATH], src[MAX_PATH];
    _snwprintf(td, MAX_PATH, L"%s\\.thumbs", dir); td[MAX_PATH - 1] = 0;
    _snwprintf(mk, MAX_PATH, L"%s\\%s.up", td, wname); mk[MAX_PATH - 1] = 0;
    if (GetFileAttributesW(mk) != INVALID_FILE_ATTRIBUTES) return TRUE;
    if (CreateDirectoryW(td, NULL)) SetFileAttributesW(td, FILE_ATTRIBUTE_HIDDEN);
    _snwprintf(src, MAX_PATH, L"%s\\%s.jpg", dir, wname); src[MAX_PATH - 1] = 0;
    _snwprintf(jp, MAX_PATH, L"%s\\%s.jpg", td, wname); jp[MAX_PATH - 1] = 0;
    void *img = NULL, *th = NULL; UINT iw = 0, ih = 0; BOOL ok = FALSE;
    if (GdipLoadImageFromFile(src, &img) != 0 || !img) return FALSE;
    GdipGetImageWidth(img, &iw); GdipGetImageHeight(img, &ih);
    if (iw >= 64 && ih >= 64) {
        UINT tw = 320, thh = (UINT)((ULONGLONG)ih * 320 / iw); if (thh < 32) thh = 32; if (thh > 480) thh = 480;
        if (GdipGetImageThumbnail(img, tw, thh, &th, NULL, NULL) == 0 && th) {
            ULONG q = 80; XEncParams ep; ep.Count = 1; ep.Parameter[0].Guid = XC_ENC_QUALITY; ep.Parameter[0].NumberOfValues = 1; ep.Parameter[0].Type = 4; ep.Parameter[0].Value = &q;
            ok = GdipSaveImageToFile(th, jp, &XC_JPEG, &ep) == 0;
            GdipDisposeImage(th);
        }
    }
    GdipDisposeImage(img);
    if (!ok) return FALSE;
    long len = 0; char *jpg = read_all(jp, &len);
    ok = FALSE;
    if (jpg && len > 200 && len < 300000) {
        char n8[48], path[200]; WideCharToMultiByte(CP_UTF8, 0, wname, -1, n8, sizeof(n8), NULL, NULL);
        _snprintf(path, sizeof(path), "/xc_api.php?a=vthumb&t=s&d=%s&n=%s", g_id, n8); path[sizeof(path) - 1] = 0;
        char *r = share_post(path, jpg, (DWORD)len);
        ok = r && !strncmp(r, "ok", 2);
        free(r);
    }
    free(jpg);
    if (ok) { HANDLE f = CreateFileW(mk, GENERIC_WRITE, 0, NULL, CREATE_ALWAYS, FILE_ATTRIBUTE_NORMAL, NULL); if (f != INVALID_HANDLE_VALUE) CloseHandle(f); }
    return ok;
}
/* o'yin yopilgach (vthumb_thread): hali yuborilmagan skrinshotlar */
static void sthumb_sweep(void)
{
    wchar_t dir[MAX_PATH], pat[MAX_PATH];
    if (!shot_dir(dir)) return;
    _snwprintf(pat, MAX_PATH, L"%s\\xc_*.jpg", dir); pat[MAX_PATH - 1] = 0;
    WIN32_FIND_DATAW fd; HANDLE h = FindFirstFileW(pat, &fd); int n = 0;
    if (h == INVALID_HANDLE_VALUE) return;
    do {
        wchar_t wn[32]; char an[32]; size_t L = wcslen(fd.cFileName);
        if (L < 22 || L > 25) continue;
        lstrcpynW(wn, fd.cFileName, (int)(L - 3));
        WideCharToMultiByte(CP_UTF8, 0, wn, -1, an, sizeof(an), NULL, NULL);
        if (shot_name_ok(an)) sthumb_one(dir, wn);
    } while (++n < 100 && FindNextFileW(h, &fd));
    FindClose(h);
}
static void shot_thumb_now(const wchar_t *path)   /* bitta JPEG ni kichraytirish - bir necha ms, o'yinga ta'sir qilmaydi */
{
    wchar_t dir[MAX_PATH], wn[32]; const wchar_t *b = wcsrchr(path, L'\\');
    if (!b || !shot_dir(dir)) return;
    lstrcpynW(wn, b + 1, 32); wchar_t *dot = wcsrchr(wn, L'.'); if (dot) *dot = 0;
    ULONG_PTR tok = 0; XGdipStartupInput si = { 1, NULL, FALSE, FALSE };
    if (GdiplusStartup(&tok, &si, NULL) != 0) return;
    sthumb_one(dir, wn);
    GdiplusShutdown(tok);
}
/* menyuga: yangi skrinshot (o'yin paytida - darhol ro'yxatda ko'rinsin) */
static void shot_report(const wchar_t *path)
{
    WIN32_FILE_ATTRIBUTE_DATA fa; char url[300], nm[24] = "";
    const wchar_t *b = wcsrchr(path, L'\\');
    if (!b) return;
    WideCharToMultiByte(CP_UTF8, 0, b + 1, -1, nm, sizeof(nm), NULL, NULL);
    char *dot = strrchr(nm, '.'); if (dot) *dot = 0;
    if (!shot_name_ok(nm)) return;
    ULONGLONG kb = GetFileAttributesExW(path, GetFileExInfoStandard, &fa) ? ((((ULONGLONG)fa.nFileSizeHigh << 32) | fa.nFileSizeLow) + 512) / 1024 : 0;
    _snprintf(url, sizeof(url), XC_SITE "xc_api.php?a=vadd&t=s&d=%s&n=%s&kb=%u", g_id, nm, (unsigned)kb); url[sizeof(url) - 1] = 0;
    free(http_get(url, NULL));
}

/* F10 - yozish, F9 - oxirgi 30 soniya. RegisterHotKey (klaviatura kuzatuvchisi emas) - faqat o'yin oynasi oldinda bo'lsa ishlaydi.
 * Tugmalar o'yinga bormaydi. */
static HANDLE g_hk_th = NULL;

static DWORD WINAPI rec_hotkey_thread(LPVOID unused)
{
    (void)unused;
    MSG m;
    PeekMessageW(&m, NULL, WM_USER, WM_USER, PM_NOREMOVE);              /* navbat yaratilsin */
    BOOL reg = RegisterHotKey(NULL, 0xC10, 0x4000 /* MOD_NOREPEAT */, REC_HOTKEY);
    BOOL reg11 = RegisterHotKey(NULL, 0xC11, 0x4000 /* MOD_NOREPEAT */, VK_F11);   /* F11 - skrinshot */
    BOOL reg9 = FALSE;                                                  /* F9 (oxirgi 30 soniya) o'chirilgan - orqa fonda doim yozish o'yinni qotirardi */
    CoInitializeEx(NULL, COINIT_APARTMENTTHREADED);
    rec_quality();
    g_rb = 0; g_buf_want = 0; g_buf_fail = 0;                           /* F9 buferi hammada o'chiq */
    SetTimer(NULL, 0, 8000, NULL);                                      /* o'yin ochilib, to'liq ekranga o'tgach - bufer */
    while (GetMessageW(&m, NULL, 0, 0) > 0) {
        if (m.hwnd) { TranslateMessage(&m); DispatchMessageW(&m); continue; }   /* ekrandagi belgi oynasi */
        if (m.message == WM_TIMER) { KillTimer(NULL, m.wParam); buf_start(); continue; }
        if (m.message == WM_REC_STATE) {
            if (m.wParam == 100) buf_start();
            else if (m.wParam == 101) SetTimer(NULL, 0, 3000, NULL);
            else if (m.wParam == 102) SetTimer(NULL, 0, g_buf_fail < 4 ? 15000 : 60000, NULL);   /* bufer ochilmadi - 15 soniya, keyin har daqiqa */
            else ov_show((int)m.wParam);
            continue;
        }
        if (m.message == WM_HOTKEY) {
            HWND fg = GetForegroundWindow(); DWORD pid = 0;
            GetWindowThreadProcessId(fg, &pid);
            if (pid != g_game_pid) continue;
            if (!g_rec_wnd) g_rec_wnd = fg;
            if (m.wParam == 0xC10) rec_toggle(fg);
            else if (m.wParam == 0xC11) shot_take(fg);
            else if (m.wParam == 0xC09) {
                if (g_buf_run) { InterlockedExchange(&g_clip_req, 1); Beep(1400, 60); }
                else if (!g_rec_run) ov_show(!g_rb ? 5 : g_buf_fail >= 4 ? 7 : 8);   /* yoqilgan, lekin bu kompyuterda ishlamadi / o'chirilgan */
            }
        }
    }
    if (reg) UnregisterHotKey(NULL, 0xC10);
    if (reg11) UnregisterHotKey(NULL, 0xC11);
    if (reg9) UnregisterHotKey(NULL, 0xC09);
    ov_close();
    CoUninitialize();
    return 0;
}

/* o'yin oynasi (shu jarayonning eng katta ko'rinadigan oynasi) */
typedef struct { DWORD pid; HWND best; LONG area; } GameFind;
static BOOL CALLBACK game_enum(HWND h, LPARAM l)
{
    GameFind *g = (GameFind *)l; DWORD pid = 0; RECT r;
    GetWindowThreadProcessId(h, &pid);
    if (pid == g->pid && IsWindowVisible(h) && GetWindowRect(h, &r)) {
        LONG a = (r.right - r.left) * (r.bottom - r.top);
        if (a > g->area) { g->area = a; g->best = h; }
    }
    return TRUE;
}
static HWND game_window(void)
{
    GameFind g = { g_game_pid, NULL, 0 };
    if (!g.pid) return NULL;
    EnumWindows(game_enum, (LPARAM)&g);
    return g.best;
}
/* oynani oldinga: Windows boshqa dasturga oldinga chiqishni man qiladi - qisqa "eng ustida" + kirish navbatini ulash */
static void win_to_front(HWND w)
{
    HWND fg = GetForegroundWindow();
    DWORD me = GetCurrentThreadId(), ft = fg ? GetWindowThreadProcessId(fg, NULL) : 0;
    if (ft && ft != me) AttachThreadInput(ft, me, TRUE);
    SetWindowPos(w, HWND_TOPMOST, 0, 0, 0, 0, SWP_NOMOVE | SWP_NOSIZE | SWP_SHOWWINDOW);
    SetWindowPos(w, HWND_NOTOPMOST, 0, 0, 0, 0, SWP_NOMOVE | SWP_NOSIZE | SWP_SHOWWINDOW);
    BringWindowToTop(w); SetForegroundWindow(w); SetActiveWindow(w);
    if (ft && ft != me) AttachThreadInput(ft, me, FALSE);
}
/* menyudan video/papka ochilganda: o'yin yig'iladi, ochilgan dastur oldinga chiqa oladi */
static void game_minimize_for_shell(void)
{
    HWND g = game_window();
    if (g) ShowWindowAsync(g, SW_MINIMIZE);
    AllowSetForegroundWindow(ASFW_ANY);
    Sleep(300);
}

#include "xc_edit.c"   /* video muharriri (menyu > Demo > ✂) */

/* o'yin paytida menyudagi "Videolarim" tugmalari: sayt navbatidan buyruqlarni olib bajaradi (har 4 soniya) */
static HANDLE g_vp_th = NULL, g_vp_stop = NULL;
/* ---- klipni ulashish: saytga 900 KB lik bo'laklar bilan (ko'p hostinglarda so'rov chegarasi 1 MB; uzilsa - shu joydan davom) ---- */
#define SHARE_CHUNK (900 * 1024)
static volatile LONG g_share_busy = 0;
typedef struct { wchar_t f[MAX_PATH]; char tk[40]; } ShareJob;
static char *share_post(const char *path, const void *data, DWORD len)
{
    static BOOL no_tls = FALSE;                /* faqat ulashish uchun: bitta bo'lak uzilgani launcherning boshqa so'rovlarini http ga o'tkazmasin */
    for (int sec = (g_https_bad || no_tls) ? 0 : 1; sec >= 0; sec--) {
        HINTERNET c = InternetConnectA(g_net, "mmb.boost-top.com", sec ? INTERNET_DEFAULT_HTTPS_PORT : INTERNET_DEFAULT_HTTP_PORT, NULL, NULL, INTERNET_SERVICE_HTTP, 0, 0);
        if (!c) continue;
        HINTERNET r = HttpOpenRequestA(c, "POST", path, NULL, NULL, NULL, INTERNET_FLAG_RELOAD | INTERNET_FLAG_NO_CACHE_WRITE | INTERNET_FLAG_NO_UI | (sec ? INTERNET_FLAG_SECURE : 0), 0);
        char *out = NULL;
        if (r && HttpSendRequestA(r, "Content-Type: application/octet-stream\r\n", (DWORD)-1L, (LPVOID)data, len)) {
            out = (char *)calloc(1, 257);
            DWORD got, n = 0;
            while (out && n < 256 && InternetReadFile(r, out + n, 256 - n, &got) && got) n += got;
        }
        if (r) InternetCloseHandle(r);
        InternetCloseHandle(c);
        if (out) return out;
        if (sec && !r) no_tls = TRUE;          /* so'rov ochilmadi (eski Windows / sertifikat) - keyingi bo'laklar http bilan */
    }
    return NULL;
}
#define SHARE_FIT (45ULL * 1024 * 1024)        /* Telegram bot 50 MB gacha videoni qabul qiladi - zaxira bilan */
static DWORD WINAPI share_thread(LPVOID arg)
{
    ShareJob *j = (ShareJob *)arg;
    BOOL ok = FALSE, longv = FALSE;
    wchar_t tmp[MAX_PATH] = L"";
    SetThreadPriority(GetCurrentThread(), THREAD_PRIORITY_BELOW_NORMAL);   /* o'yin paytida ham o'yindan oldin turmasin */
    CoInitializeEx(NULL, COINIT_MULTITHREADED);
    {   /* katta video: avval kichraytiramiz (720p, 45 MB gacha) - sayt va Telegram'ga sig'adi, xira bo'lmaydi */
        WIN32_FILE_ATTRIBUTE_DATA fa;
        if (GetFileAttributesExW(j->f, GetFileExInfoStandard, &fa) && (((ULONGLONG)fa.nFileSizeHigh << 32) | fa.nFileSizeLow) > SHARE_FIT) {
            char path[120]; _snprintf(path, sizeof(path), "/xc_api.php?a=clipstat&tk=%s&s=c", j->tk); path[sizeof(path) - 1] = 0;
            free(share_post(path, "", 0));
            if (GetTempPathW(MAX_PATH - 40, tmp)) { size_t L = wcslen(tmp); _snwprintf(tmp + L, MAX_PATH - L, L"xc_share_%.8S.mp4", j->tk); tmp[MAX_PATH - 1] = 0; }
            int tr = XC_TC_FAIL;
            if (tmp[0] && rec_load() && SUCCEEDED(rf.MFStartup(0x00020070, 0))) {
                tr = transcode_small(j->f, tmp, SHARE_FIT, 1.0);
                WIN32_FILE_ATTRIBUTE_DATA ta;
                if (tr == XC_TC_OK && GetFileAttributesExW(tmp, GetFileExInfoStandard, &ta) && (((ULONGLONG)ta.nFileSizeHigh << 32) | ta.nFileSizeLow) > SHARE_FIT + SHARE_FIT / 10)
                    tr = transcode_small(j->f, tmp, SHARE_FIT, 0.75);          /* siqgich bitreytdan oshib ketdi - bir oz kamroq */
                rf.MFShutdown();
            }
            if (tr == XC_TC_LONG) longv = TRUE;
            if (tr != XC_TC_OK) tmp[0] = 0;
        }
    }
    HANDLE h = longv ? INVALID_HANDLE_VALUE : CreateFileW(tmp[0] ? tmp : j->f, GENERIC_READ, FILE_SHARE_READ | FILE_SHARE_DELETE, NULL, OPEN_EXISTING, 0, NULL);
    BYTE *buf = (BYTE *)malloc(SHARE_CHUNK);
    LARGE_INTEGER sz; sz.QuadPart = 0;
    if (h != INVALID_HANDLE_VALUE && buf && GetFileSizeEx(h, &sz) && sz.QuadPart > 0 && sz.QuadPart <= 60LL * 1024 * 1024) {
        LONGLONG off = 0; int fails = 0, guard = 0;
        while (off < sz.QuadPart && fails < 5 && guard++ < 400) {   /* 60 MB / 900 KB = 69 bo'lak - qayta yuborishlar bilan ham yetadi */
            LARGE_INTEGER pos; pos.QuadPart = off;
            DWORD want = (DWORD)(sz.QuadPart - off > SHARE_CHUNK ? SHARE_CHUNK : sz.QuadPart - off), got = 0;
            if (!SetFilePointerEx(h, pos, NULL, FILE_BEGIN) || !ReadFile(h, buf, want, &got, NULL) || got != want) break;
            char path[200];
            _snprintf(path, sizeof(path), "/xc_api.php?a=clipup&tk=%s&off=%lld&tot=%lld", j->tk, off, sz.QuadPart); path[sizeof(path) - 1] = 0;
            char *r = share_post(path, buf, got);
            long long n = -1;
            if (r && (sscanf(r, "ok %lld", &n) == 1 || sscanf(r, "off %lld", &n) == 1) && n >= 0 && n <= sz.QuadPart) { off = n; fails = 0; }
            else if (r && (!strncmp(r, "gone", 4) || !strncmp(r, "big", 3))) { free(r); break; }
            else { fails++; Sleep(2000 * fails); }
            free(r);
        }
        if (off == sz.QuadPart) {
            char path[160];
            _snprintf(path, sizeof(path), "/xc_api.php?a=clipdone&tk=%s", j->tk); path[sizeof(path) - 1] = 0;
            for (int i = 0; i < 3 && !ok; i++) { char *r = share_post(path, "", 0); ok = r && !strncmp(r, "ok ", 3); if (r && !strncmp(r, "bad", 3)) i = 3; free(r); if (!ok) Sleep(2000); }
        }
    }
    if (h != INVALID_HANDLE_VALUE) CloseHandle(h);
    if (tmp[0]) DeleteFileW(tmp);
    CoUninitialize();
    if (!ok) {                                           /* menyu "..." da qolib ketmasin - saytga aytamiz (l - juda uzun) */
        char path[120]; _snprintf(path, sizeof(path), "/xc_api.php?a=clipfail&tk=%s%s", j->tk, longv ? "&r=l" : ""); path[sizeof(path) - 1] = 0;
        free(share_post(path, "", 0));
    }
    free(buf); free(j);
    if (g_hk_tid) PostThreadMessageW(g_hk_tid, WM_REC_STATE, ok ? 9 : 10, 0);
    InterlockedDecrement(&g_share_busy);
    return 0;
}

/* ---- LAN: lokal tarmoqdagi CS 1.6 serverlari (menyu "LAN" bo'limi so'raganda). 27015-27020 portlarga keng tarqatma A2S_INFO,
 * javoblar ('m' - GoldSrc, 'I' - yangi format, 'A' - challenge -> qayta so'rov) 1.6 soniya yig'iladi va saytga yuboriladi */
static volatile LONG g_lan_busy = 0;
static const wchar_t *g_lan_dump = NULL;   /* avtomatik test: ro'yxat faylga ham yoziladi */
static wchar_t g_lan_js[MAX_PATH] = L"";   /* oflayn: ro'yxat platform/xclient/lan.js ga (saytga emas) */
static const char *lan_str(const char *p, const char *end, char *out, int cap)
{
    int n = 0; while (p < end && *p) { if (n < cap - 1) { char ch = *p; out[n++] = (ch == '|' || ch == ';' || (unsigned char)ch < 32) ? ' ' : ch; } p++; }
    out[n] = 0; return p < end ? p + 1 : end;
}
static DWORD WINAPI lan_thread(LPVOID unused)
{
    (void)unused;
    WSADATA wd; char list[3000] = ""; size_t ll = 0; int found = 0;
    if (WSAStartup(MAKEWORD(2, 2), &wd) == 0) {
        SOCKET s = socket(AF_INET, SOCK_DGRAM, IPPROTO_UDP);
        if (s != INVALID_SOCKET) {
            BOOL on = TRUE; setsockopt(s, SOL_SOCKET, SO_BROADCAST, (const char *)&on, sizeof(on));
            static const char q[] = "\xFF\xFF\xFF\xFFTSource Engine Query";   /* oxiridagi \0 ham yuboriladi */
            struct sockaddr_in a; ZeroMemory(&a, sizeof(a)); a.sin_family = AF_INET; a.sin_addr.s_addr = INADDR_BROADCAST;
            for (int port = 27015; port <= 27020; port++) { a.sin_port = htons((u_short)port); sendto(s, q, sizeof(q), 0, (struct sockaddr *)&a, sizeof(a)); }
            /* 255.255.255.255 Windows'da faqat bitta tarmoq kartasidan chiqadi (VPN/VirtualBox bo'lsa - noto'g'risidan).
             * Har bir faol tarmoqning o'z keng tarqatma manziliga ham yuboramiz (masalan 192.168.1.255) */
            { ULONG sz = 16384; IP_ADAPTER_ADDRESSES *aa = (IP_ADAPTER_ADDRESSES *)malloc(sz);
              if (aa && GetAdaptersAddresses(AF_INET, GAA_FLAG_SKIP_ANYCAST | GAA_FLAG_SKIP_MULTICAST | GAA_FLAG_SKIP_DNS_SERVER, NULL, aa, &sz) == NO_ERROR) {
                  for (IP_ADAPTER_ADDRESSES *x = aa; x; x = x->Next) {
                      if (x->OperStatus != IfOperStatusUp || x->IfType == IF_TYPE_SOFTWARE_LOOPBACK) continue;
                      for (IP_ADAPTER_UNICAST_ADDRESS *u = x->FirstUnicastAddress; u; u = u->Next) {
                          if (!u->Address.lpSockaddr || u->Address.lpSockaddr->sa_family != AF_INET) continue;
                          ULONG ip = ntohl(((struct sockaddr_in *)u->Address.lpSockaddr)->sin_addr.s_addr), pl = u->OnLinkPrefixLength;
                          if (pl < 8 || pl > 30 || (ip >> 16) == 0xA9FE) continue;          /* 169.254 - tarmoq yo'q */
                          ULONG bc = ip | (0xFFFFFFFFUL >> pl);
                          struct sockaddr_in b2 = a; b2.sin_addr.s_addr = htonl(bc);
                          for (int port = 27015; port <= 27020; port++) { b2.sin_port = htons((u_short)port); sendto(s, q, sizeof(q), 0, (struct sockaddr *)&b2, sizeof(b2)); }
                      }
                  }
              }
              free(aa); }
            DWORD t0 = GetTickCount(); char seen[40][24], seenk[40][100]; int ns = 0;
            while (GetTickCount() - t0 < 1600 && found < 40) {
                fd_set fs; FD_ZERO(&fs); FD_SET(s, &fs); struct timeval tv = { 0, 200000 };
                if (select(0, &fs, NULL, NULL, &tv) <= 0) continue;
                char b[1400]; struct sockaddr_in from; int fl = sizeof(from);
                int n = recvfrom(s, b, sizeof(b), 0, (struct sockaddr *)&from, &fl);
                if (n < 6 || *(int *)b != -1) continue;
                const char *p = b + 5, *end = b + n; char name[64], map[32], tmp[64]; int pl = 0, mx = 0;
                if (b[4] == 'A' && n >= 9) {                       /* challenge: so'rov + 4 bayt */
                    char q2[sizeof(q) + 4]; memcpy(q2, q, sizeof(q)); memcpy(q2 + sizeof(q), b + 5, 4);
                    sendto(s, q2, sizeof(q2), 0, (struct sockaddr *)&from, fl); continue;
                }
                if (b[4] == 'm') { p = lan_str(p, end, tmp, sizeof(tmp)); p = lan_str(p, end, name, sizeof(name)); p = lan_str(p, end, map, sizeof(map)); p = lan_str(p, end, tmp, sizeof(tmp)); p = lan_str(p, end, tmp, sizeof(tmp)); if (p + 2 <= end) { pl = (unsigned char)p[0]; mx = (unsigned char)p[1]; } }
                else if (b[4] == 'I') { p++; p = lan_str(p, end, name, sizeof(name)); p = lan_str(p, end, map, sizeof(map)); p = lan_str(p, end, tmp, sizeof(tmp)); p = lan_str(p, end, tmp, sizeof(tmp)); p += 2; if (p + 2 <= end) { pl = (unsigned char)p[0]; mx = (unsigned char)p[1]; } }
                else continue;
                char ip[24]; unsigned long ad = ntohl(from.sin_addr.s_addr);
                _snprintf(ip, sizeof(ip), "%lu.%lu.%lu.%lu:%u", (ad >> 24) & 255, (ad >> 16) & 255, (ad >> 8) & 255, ad & 255, (unsigned)ntohs(from.sin_port)); ip[23] = 0;
                /* bitta server bir nechta tarmoq kartasidan javob beradi (VirtualBox, Hyper-V) - nom+xarita+port bo'yicha bittasi qoladi */
                char key[100]; _snprintf(key, sizeof(key), "%s|%s|%u", name, map, (unsigned)ntohs(from.sin_port)); key[99] = 0;
                int dup = 0; for (int i = 0; i < ns; i++) if (!strcmp(seen[i], ip) || !strcmp(seenk[i], key)) dup = 1;
                if (dup || ns >= 40) continue;
                lstrcpynA(seenk[ns], key, 100); lstrcpynA(seen[ns++], ip, 24);
                char one[160]; _snprintf(one, sizeof(one), "%s%s|%s|%s|%d|%d", found ? ";" : "", ip, name, map, pl, mx); one[159] = 0;
                if (ll + strlen(one) + 1 < sizeof(list)) { strcat(list, one); ll += strlen(one); found++; }
            }
            closesocket(s);
        }
        WSACleanup();
    }
    if (g_lan_dump) { FILE *df = _wfopen(g_lan_dump, L"wb"); if (df) { fputs(list, df); fclose(df); } }
    if (g_lan_js[0]) {                                   /* oflayn menyu o'qiydi: window.XC_LAN = "..." (vaqtinchalik fayl -> almashtirish) */
        wchar_t tmp[MAX_PATH]; _snwprintf(tmp, MAX_PATH, L"%s.tmp", g_lan_js); tmp[MAX_PATH - 1] = 0;
        FILE *jf = _wfopen(tmp, L"wb");
        if (jf) {
            fputs("window.XC_LAN = \"", jf);
            for (const unsigned char *c = (const unsigned char *)list; *c; c++) {
                if (*c == '"' || *c == '\\') fprintf(jf, "\\%c", *c);
                else if (*c < 32) fputc(' ', jf);
                else fputc(*c, jf);
            }
            fputs("\";\n", jf); fclose(jf);
            MoveFileExW(tmp, g_lan_js, MOVEFILE_REPLACE_EXISTING);
        }
        InterlockedExchange(&g_lan_busy, 0);
        return 0;
    }
    char esc[9000], url[9400]; url_escape(esc, sizeof(esc), list);
    _snprintf(url, sizeof(url), XC_SITE "xc_api.php?a=lanset&d=%s&l=%s", g_id, esc); url[sizeof(url) - 1] = 0;
    free(http_get(url, NULL));
    InterlockedExchange(&g_lan_busy, 0);
    return 0;
}
/* LAN server (botlar bilan mashq, do'stlar qo'shiladi): Windows firewall o'yinga kiruvchi ulanishga ruxsat bermasa, boshqalar
 * serverni ko'rmaydi va ulana olmaydi. O'yinchi bir marta "Отмена" bosgan bo'lsa Windows o'yinni BLOKLAYDI (blok qoidasi ruxsatdan ustun).
 * Shuning uchun: shu dasturlarning eski qoidalari o'chiriladi va ruxsat qo'shiladi (bir marta, Windows "Да" so'raydi) */
static int run_hidden(const wchar_t *exe, wchar_t *args, DWORD wait)
{
    STARTUPINFOW si = { sizeof(si) }; PROCESS_INFORMATION pi; si.dwFlags = STARTF_USESHOWWINDOW; si.wShowWindow = SW_HIDE;
    if (!CreateProcessW(exe, args, NULL, NULL, FALSE, CREATE_NO_WINDOW, NULL, NULL, &si, &pi)) return -1;
    DWORD code = (DWORD)-1; if (WaitForSingleObject(pi.hProcess, wait) == WAIT_OBJECT_0) GetExitCodeProcess(pi.hProcess, &code);
    CloseHandle(pi.hThread); CloseHandle(pi.hProcess); return (int)code;
}
static DWORD WINAPI fw_thread(LPVOID unused)
{
    (void)unused;
    wchar_t sys[MAX_PATH], ns[MAX_PATH], a[600], cs[MAX_PATH], hl[MAX_PATH];
    GetSystemDirectoryW(sys, MAX_PATH); _snwprintf(ns, MAX_PATH, L"%s\\netsh.exe", sys); ns[MAX_PATH - 1] = 0;
    _snwprintf(a, 600, L"netsh advfirewall firewall show rule name=\"CS 1.6 LAN (X CLIENT)\""); a[599] = 0;
    if (run_hidden(ns, a, 8000) == 0 && ini_int(L"fwok") == 1) return 0;     /* qoida bor */
    path_join(cs, g_dir, L"cstrike.exe"); path_join(hl, g_dir, L"hl.exe");
    wchar_t cmd[2400];
    _snwprintf(cmd, 2400, L"/c netsh advfirewall firewall delete rule name=all program=\"%s\" & netsh advfirewall firewall delete rule name=all program=\"%s\" & "
        L"netsh advfirewall firewall add rule name=\"CS 1.6 LAN (X CLIENT)\" dir=in action=allow program=\"%s\" enable=yes profile=any & "
        L"netsh advfirewall firewall add rule name=\"CS 1.6 LAN (X CLIENT)\" dir=in action=allow program=\"%s\" enable=yes profile=any & "
        L"netsh advfirewall firewall add rule name=\"CS 1.6 LAN (X CLIENT)\" dir=out action=allow program=\"%s\" enable=yes profile=any & "
        L"netsh advfirewall firewall add rule name=\"CS 1.6 LAN (X CLIENT)\" dir=out action=allow program=\"%s\" enable=yes profile=any", cs, hl, cs, hl, cs, hl);
    cmd[2399] = 0;
    SHELLEXECUTEINFOW se = { sizeof(se) }; se.fMask = SEE_MASK_NOCLOSEPROCESS | SEE_MASK_FLAG_NO_UI; se.lpVerb = L"runas"; se.lpFile = L"cmd.exe"; se.lpParameters = cmd; se.nShow = SW_HIDE;
    if (ShellExecuteExW(&se) && se.hProcess) {
        WaitForSingleObject(se.hProcess, 30000); CloseHandle(se.hProcess);
        if (run_hidden(ns, a, 8000) == 0) { ini_set_int(L"fwok", 1); prob_send("fw_ok", 0); return 0; }
    }
    prob_send("fw_fail", 0);                               /* "Да" bosilmadi - LAN serverga boshqalar ulana olmaydi */
    return 0;
}
static volatile LONG g_fw_busy = 0;
static void fw_fix(void)
{
    if (InterlockedExchange(&g_fw_busy, 1)) return;
    HANDLE t = CreateThread(NULL, 0, fw_thread, NULL, 0, NULL); if (t) CloseHandle(t);
    /* g_fw_busy qaytarilmaydi - bir sessiyada bir marta yetadi */
}
/* ---- Internet orqali o'z serveri (relay): uy kompyuteri router orqasida - do'stlar unga to'g'ridan-to'g'ri ulana olmaydi.
 * Launcher VPS'dagi relay'ga o'zi ulanadi (chiquvchi UDP - har qanday internetda ishlaydi), relay ochiq port beradi
 * (masalan 51.89.39.107:27105). Do'stlarning paketlari relay -> launcher -> o'yin (127.0.0.1:27015), javob teskari yo'l bilan.
 * Har bir do'stga alohida lokal soket - o'yin ularni alohida o'yinchi deb ko'radi (127.0.0.1 - LAN, sv_lan 1 qabul qiladi).
 * Protokol: tools/relay/xc_relay.py. Server yopilsa (60 s javob bermasa) yoki menyu "relay 0" yuborsa - to'xtaydi */
static volatile LONG g_rl_busy = 0, g_rl_stop = 0;
static int rl_a2s(int port, char *name, int nc, char *map, int mc, int *pl, int *mx, int *pw)
{
    SOCKET s = socket(AF_INET, SOCK_DGRAM, IPPROTO_UDP);
    if (s == INVALID_SOCKET) return 0;
    static const char q[] = "\xFF\xFF\xFF\xFFTSource Engine Query";
    struct sockaddr_in a; ZeroMemory(&a, sizeof(a)); a.sin_family = AF_INET; a.sin_addr.s_addr = htonl(INADDR_LOOPBACK); a.sin_port = htons((u_short)port);
    int ok = 0; DWORD t0 = GetTickCount();
    sendto(s, q, sizeof(q), 0, (struct sockaddr *)&a, sizeof(a));
    while (!ok && GetTickCount() - t0 < 700) {
        fd_set fs; FD_ZERO(&fs); FD_SET(s, &fs); struct timeval tv = { 0, 150000 };
        if (select(0, &fs, NULL, NULL, &tv) <= 0) continue;
        char b[1400]; int n = recv(s, b, sizeof(b), 0);
        if (n < 6 || *(int *)b != -1) continue;
        const char *p = b + 5, *end = b + n; char tmp[64];
        if (b[4] == 'A' && n >= 9) {
            char q2[sizeof(q) + 4]; memcpy(q2, q, sizeof(q)); memcpy(q2 + sizeof(q), b + 5, 4);
            sendto(s, q2, sizeof(q2), 0, (struct sockaddr *)&a, sizeof(a)); continue;
        }
        if (b[4] == 'm') { p = lan_str(p, end, tmp, sizeof(tmp)); p = lan_str(p, end, name, nc); p = lan_str(p, end, map, mc); p = lan_str(p, end, tmp, sizeof(tmp)); p = lan_str(p, end, tmp, sizeof(tmp)); }
        else if (b[4] == 'I') { p++; p = lan_str(p, end, name, nc); p = lan_str(p, end, map, mc); p = lan_str(p, end, tmp, sizeof(tmp)); p = lan_str(p, end, tmp, sizeof(tmp)); p += 2; }
        else continue;
        *pl = p + 1 < end ? (unsigned char)p[0] : 0; *mx = p + 1 < end ? (unsigned char)p[1] : 0;
        *pw = p + 5 < end ? (p[5] != 0) : 0;            /* pl, max, (protokol|bot), tur, OS, parol */
        ok = 1;
    }
    closesocket(s);
    return ok;
}
static void rl_report(int on, const char *host, int pub, const char *nm, const char *mp, int pl, int mx, int pw)
{
    char en[200], em[100], url[700];
    url_escape(en, sizeof(en), nm ? nm : ""); url_escape(em, sizeof(em), mp ? mp : "");
    _snprintf(url, sizeof(url), XC_SITE "xc_api.php?a=relayset&d=%s&on=%d&ad=%s:%d&n=%s&m=%s&pl=%d&mx=%d&pw=%d", g_id, on, host ? host : "", pub, en, em, pl, mx, pw);
    url[sizeof(url) - 1] = 0;
    free(http_get(url, NULL));
}
typedef struct { USHORT cid; SOCKET s; DWORD seen; } RlCli;
/* Server ma'lumoti (A2S) + saytga hisobot alohida oqimda: saytga HTTP so'rov 0.2-3 s davom etadi - relay oqimida qilinsa
 * shu vaqt do'stlarning paketlari to'xtab, o'yin har 15 s da "qotadi" */
typedef struct { int gport, pub; char host[64]; } RlInfo;
static volatile LONG g_rl_ibusy = 0, g_rl_ires = -1;          /* ires: -1 hali yo'q, 0 server javob bermadi, 1 ok */
static DWORD WINAPI rl_info_thread(LPVOID p)
{
    RlInfo *ri = (RlInfo *)p; char nm[64] = "", mp[32] = ""; int pl = 0, mx = 0, pw = 0;
    int ok = rl_a2s(ri->gport, nm, sizeof(nm), mp, sizeof(mp), &pl, &mx, &pw);
    if (ok && !g_rl_stop) rl_report(1, ri->host, ri->pub, nm, mp, pl, mx, pw);
    free(ri);
    InterlockedExchange(&g_rl_ires, ok); InterlockedExchange(&g_rl_ibusy, 0);
    return 0;
}
#ifndef SIO_UDP_CONNRESET
#define SIO_UDP_CONNRESET _WSAIOW(IOC_VENDOR, 12)
#endif
/* Windows: UDP javobiga "port yopiq" (ICMP) kelsa keyingi recv xato beradi - o'chiramiz */
static void rl_noreset(SOCKET s) { BOOL f = FALSE; DWORD br = 0; WSAIoctl(s, SIO_UDP_CONNRESET, &f, sizeof(f), NULL, 0, &br, NULL, NULL); }
static DWORD WINAPI relay_thread(LPVOID unused)
{
    (void)unused;
    WSADATA wd; RlCli cl[32]; int ncl = 0; SOCKET c = INVALID_SOCKET;
    char host[64] = "", tok[160] = "", nm[64] = "", mp[32] = "", buf[2100];
    int cport = 0, gport = 0, pl = 0, mx = 0, pw = 0, pub = 0, reported = 0, infoFail = 0, hellos = 0;
    DWORD sid = 0, tTok = 0, tHello = 0, tAck = 0, tK = 0, tInfo = 0;
    if (WSAStartup(MAKEWORD(2, 2), &wd) != 0) { InterlockedExchange(&g_rl_busy, 0); return 0; }
    /* o'yin serveri qaysi portda (27015..27020). Xarita yuklanguncha kutamiz (sekin kompyuterda 30-60 s) */
    for (int i = 0; i < 45 && !gport && !g_rl_stop; i++) {
        for (int p = 27015; p <= 27020 && !gport; p++) if (rl_a2s(p, nm, sizeof(nm), mp, sizeof(mp), &pl, &mx, &pw)) gport = p;
        if (!gport) Sleep(1500);
    }
    if (!gport) { if (!g_rl_stop) prob_send("rl_nosrv", 0); goto done; }
    for (;;) {
        if (g_rl_stop) break;
        DWORD now = GetTickCount();
        if (!sid && (!tok[0] || now - tTok > 8 * 60000)) {          /* token: 10 daqiqa amal qiladi */
            char url[200]; _snprintf(url, sizeof(url), XC_SITE "xc_api.php?a=relay_tok&d=%s", g_id); url[sizeof(url) - 1] = 0;
            char *r = http_get(url, NULL); int ok = r && sscanf(r, "ok %63s %d %159s", host, &cport, tok) == 3;
            if (r && !ok && !strncmp(r, "off", 3)) { free(r); prob_send("rl_off", 0); goto done; }
            free(r);
            if (!ok || cport < 1 || cport > 65535 || inet_addr(host) == INADDR_NONE) { tok[0] = 0; if (++hellos > 6) { prob_send("rl_tok", 0); goto done; } Sleep(5000); continue; }
            tTok = now;
            if (c != INVALID_SOCKET) closesocket(c);
            c = socket(AF_INET, SOCK_DGRAM, IPPROTO_UDP);
            struct sockaddr_in ra; ZeroMemory(&ra, sizeof(ra)); ra.sin_family = AF_INET; ra.sin_addr.s_addr = inet_addr(host); ra.sin_port = htons((u_short)cport);
            if (c == INVALID_SOCKET || connect(c, (struct sockaddr *)&ra, sizeof(ra)) != 0) { prob_send("rl_sock", 0); goto done; }
            rl_noreset(c);
        }
        if (!sid && now - tHello > 2500) {                         /* ro'yxatdan o'tish (javob yo'qolsa - qayta) */
            char h[200]; int hl = _snprintf(h, sizeof(h), "XCRH%s", tok); send(c, h, hl, 0); tHello = now;
            if (++hellos > 12) { prob_send("rl_fail", 0); goto done; }   /* ~30 s javob yo'q: VPS'da relay ishlamayapti yoki UDP bloklangan */
        }
        if (sid && now - tK > 5000) { char k[8]; memcpy(k, "XCRK", 4); DWORD ns = htonl(sid); memcpy(k + 4, &ns, 4); send(c, k, 8, 0); tK = now; }
        if (sid && now - tAck > 25000) { sid = 0; tok[0] = 0; hellos = 0; }   /* relay javob bermay qoldi - qaytadan ulanamiz */
        if (sid && now - tInfo > 15000 && !g_rl_ibusy) {          /* o'yin serveri hali ochiqmi + nom/xarita/o'yinchilar saytga (alohida oqimda) */
            tInfo = now;
            LONG res = InterlockedExchange(&g_rl_ires, -1);
            if (res == 1) { infoFail = 0; reported = 1; }
            else if (res == 0 && ++infoFail >= 4) break;           /* 60 s javob yo'q - server yopilgan */
            RlInfo *ri = (RlInfo *)malloc(sizeof(RlInfo));
            if (ri) {
                ri->gport = gport; ri->pub = pub; lstrcpynA(ri->host, host, sizeof(ri->host));
                InterlockedExchange(&g_rl_ibusy, 1);
                HANDLE th = CreateThread(NULL, 0, rl_info_thread, ri, 0, NULL);
                if (th) CloseHandle(th); else { free(ri); InterlockedExchange(&g_rl_ibusy, 0); }
            }
        }
        fd_set fs; FD_ZERO(&fs); FD_SET(c, &fs);
        for (int i = 0; i < ncl; i++) FD_SET(cl[i].s, &fs);
        struct timeval tv = { 0, 300000 };
        if (select(0, &fs, NULL, NULL, &tv) <= 0) goto idle;
        if (FD_ISSET(c, &fs)) {
            for (int k = 0; k < 64; k++) {
                u_long av = 0; if (ioctlsocket(c, FIONREAD, &av) != 0 || !av) { if (k) break; }
                int n = recv(c, buf, sizeof(buf), 0);
                if (n < 8 || memcmp(buf, "XCR", 3)) break;
                DWORD rs; memcpy(&rs, buf + 4, 4); rs = ntohl(rs);
                if (buf[3] == 'O' && n >= 10) {
                    USHORT pp; memcpy(&pp, buf + 4, 2); memcpy(&rs, buf + 6, 4);
                    sid = ntohl(rs); pub = ntohs(pp); tAck = tK = GetTickCount(); hellos = 0; tInfo = 0;
                    if (!reported) prob_send("rl_ok", 0);
                } else if (buf[3] == 'E') {
                    if (!memcmp(buf + 4, "token", 5)) { tok[0] = 0; sid = 0; }
                    else if (!memcmp(buf + 4, "nosess", 6)) sid = 0;
                    else { prob_send(!memcmp(buf + 4, "full", 4) ? "rl_full" : "rl_busy", 0); goto done; }
                } else if (buf[3] == 'k' && rs == sid) tAck = GetTickCount();
                else if (buf[3] == 'D' && n >= 10 && sid && rs == sid) {
                    tAck = GetTickCount();
                    USHORT cid; memcpy(&cid, buf + 8, 2); cid = ntohs(cid);
                    int j = 0; while (j < ncl && cl[j].cid != cid) j++;
                    if (j == ncl) {                                /* yangi do'st - o'yinga alohida soket */
                        if (ncl >= 32) continue;
                        SOCKET s = socket(AF_INET, SOCK_DGRAM, IPPROTO_UDP);
                        struct sockaddr_in la; ZeroMemory(&la, sizeof(la)); la.sin_family = AF_INET; la.sin_addr.s_addr = htonl(INADDR_LOOPBACK);
                        struct sockaddr_in ga = la; ga.sin_port = htons((u_short)gport);
                        if (s == INVALID_SOCKET || bind(s, (struct sockaddr *)&la, sizeof(la)) != 0 || connect(s, (struct sockaddr *)&ga, sizeof(ga)) != 0) { if (s != INVALID_SOCKET) closesocket(s); continue; }
                        rl_noreset(s); cl[ncl].cid = cid; cl[ncl].s = s; ncl++;
                    }
                    cl[j].seen = GetTickCount();
                    send(cl[j].s, buf + 10, n - 10, 0);
                }
                if (!av) break;
            }
        }
        for (int i = 0; i < ncl; i++) {
            if (!FD_ISSET(cl[i].s, &fs)) continue;
            int n = recv(cl[i].s, buf + 10, (int)sizeof(buf) - 10, 0);
            if (n <= 0) continue;
            memcpy(buf, "XCRD", 4); DWORD ns = htonl(sid); memcpy(buf + 4, &ns, 4); USHORT nc = htons(cl[i].cid); memcpy(buf + 8, &nc, 2);
            send(c, buf, n + 10, 0);
        }
    idle:
        for (int i = 0; i < ncl; i++) if (GetTickCount() - cl[i].seen > 90000) { closesocket(cl[i].s); cl[i] = cl[--ncl]; i--; }
    }
done:
    if (c != INVALID_SOCKET) {
        if (sid) { char x[8]; memcpy(x, "XCRX", 4); DWORD ns = htonl(sid); memcpy(x + 4, &ns, 4); send(c, x, 8, 0); }
        closesocket(c);
    }
    for (int i = 0; i < ncl; i++) closesocket(cl[i].s);
    if (reported) rl_report(0, host, pub, "", "", 0, 0, 0);
    WSACleanup();
    InterlockedExchange(&g_rl_busy, 0);
    return 0;
}
static void relay_cmd(int on)
{
    if (!on) { InterlockedExchange(&g_rl_stop, 1); return; }
    if (InterlockedExchange(&g_rl_busy, 1)) return;              /* allaqachon ishlayapti */
    InterlockedExchange(&g_rl_stop, 0);
    HANDLE t = CreateThread(NULL, 0, relay_thread, NULL, 0, NULL);
    if (t) CloseHandle(t); else InterlockedExchange(&g_rl_busy, 0);
}
/* Internetsiz o'yin: oflayn menyu (platform/xclient/offline.html) LAN serverlar ro'yxatini lan.js dan o'qiydi.
 * O'yin ochiq turguncha har 6 soniyada qidiramiz (bitta qidiruv ~1.6 s, tarmoqqa yuk sezilmaydi) */
static DWORD WINAPI lan_offline_thread(LPVOID proc)
{
    path_join(g_lan_js, g_dir, L"platform\\xclient\\lan.js");
    do lan_thread(NULL); while (WaitForSingleObject((HANDLE)proc, 6000) == WAIT_TIMEOUT);
    CloseHandle((HANDLE)proc);
    return 0;
}
static void lan_offline_start(HANDLE game)
{
    HANDLE dup = NULL;
    if (!DuplicateHandle(GetCurrentProcess(), game, GetCurrentProcess(), &dup, SYNCHRONIZE, FALSE, 0)) return;
    HANDLE t = CreateThread(NULL, 0, lan_offline_thread, dup, 0, NULL);
    if (t) CloseHandle(t); else CloseHandle(dup);
}
static void lan_scan(void)
{
    if (InterlockedExchange(&g_lan_busy, 1)) return;
    HANDLE th = CreateThread(NULL, 0, lan_thread, NULL, 0, NULL);
    if (th) CloseHandle(th); else InterlockedExchange(&g_lan_busy, 0);
}
typedef struct { DWORD pid; HWND w; } XcGw;
static BOOL CALLBACK xc_gw_cb(HWND h, LPARAM lp)
{
    XcGw *g = (XcGw *)lp; DWORD pid = 0; GetWindowThreadProcessId(h, &pid);
    if (pid == g->pid && IsWindowVisible(h) && !GetWindow(h, GW_OWNER)) { RECT r; GetWindowRect(h, &r); if (r.right - r.left >= 320) { g->w = h; return FALSE; } }
    return TRUE;
}
/* "Serverga ulanganda": o'yinchi yuklanish paytida boshqa oynaga o'tgan bo'lsa - o'yin oynasi tepaga chiqadi va/yoki ikonka miltillaydi */
static void game_on_connect(int fl)
{
    if (!g_game_pid || !fl) return;
    XcGw g = { g_game_pid, NULL }; EnumWindows(xc_gw_cb, (LPARAM)&g);
    if (!g.w || GetForegroundWindow() == g.w) return;
    if (fl & 2) { FLASHWINFO fi = { sizeof(fi), g.w, FLASHW_ALL | FLASHW_TIMERNOFG, 0, 0 }; FlashWindowEx(&fi); }
    if (fl & 1) {
        if (IsIconic(g.w)) ShowWindow(g.w, SW_RESTORE);
        DWORD me = GetCurrentThreadId(), fg = GetWindowThreadProcessId(GetForegroundWindow(), NULL);
        if (fg && fg != me) AttachThreadInput(me, fg, TRUE);
        SetWindowPos(g.w, HWND_TOPMOST, 0, 0, 0, 0, SWP_NOMOVE | SWP_NOSIZE); SetWindowPos(g.w, HWND_NOTOPMOST, 0, 0, 0, 0, SWP_NOMOVE | SWP_NOSIZE);
        SetForegroundWindow(g.w); BringWindowToTop(g.w);
        if (fg && fg != me) AttachThreadInput(me, fg, FALSE);
    }
}
/* ---- Oddiy demo (.dem) ko'rish: NextClient (cstrike.exe) ba'zi serverlarda yozilgan demolarda gameui.dll da yiqiladi.
 * Menyu "Ko'rish" -> sayt -> "dplay NOM": o'yin yopiladi, demo klassik hl.exe da ochiladi, u yopilgach X CLIENT o'yini qayta ochiladi
 * (run_game, g_dplay). Server egalari avtomatik yozdirgan demolar cstrike\ (yoki cstrike_downloads\) da turadi. */
static wchar_t g_dplay[130] = L"";
static BOOL g_demo_cycle = FALSE;
static volatile LONG g_go_classic = 0;     /* menyu: "Eski launcher" - yorliq + o'yin eski launcher menyusi bilan qayta (1.0.224) */
static volatile LONG g_game_relaunch = 0;   /* menyu: "o'yinni qayta ochish" (ekran o'lchami darhol kuchga kirsin) */
/* server yozdirgan demolar nomida probel, qavs, nuqta, kirill harflari bo'ladi - faqat yo'l belgilarini taqiqlaymiz (UTF-8) */
static BOOL dem_name_ok(const char *s)
{
    size_t n = strlen(s);
    if (!n || n > 120 || strstr(s, "..")) return FALSE;
    for (size_t i = 0; i < n; i++) { unsigned char c = (unsigned char)s[i]; if (c < 0x20 || strchr("\\/:*?\"<>|", c)) return FALSE; }
    return TRUE;
}
static void hex_enc(const char *s, char *out, size_t cap)
{
    static const char H[] = "0123456789abcdef"; size_t j = 0;
    for (; *s && j + 3 < cap; s++) { out[j++] = H[((unsigned char)*s) >> 4]; out[j++] = H[((unsigned char)*s) & 15]; }
    out[j] = 0;
}
static BOOL hex_dec(const char *h, char *out, size_t cap)
{
    size_t n = strlen(h), j = 0;
    if (!n || n % 2 || n / 2 >= cap) return FALSE;
    for (size_t i = 0; i < n; i += 2) {
        int a = isdigit((unsigned char)h[i]) ? h[i] - '0' : (h[i] >= 'a' && h[i] <= 'f') ? h[i] - 'a' + 10 : -1;
        int b = isdigit((unsigned char)h[i + 1]) ? h[i + 1] - '0' : (h[i + 1] >= 'a' && h[i + 1] <= 'f') ? h[i + 1] - 'a' + 10 : -1;
        if (a < 0 || b < 0) return FALSE;
        out[j++] = (char)(a * 16 + b);
    }
    out[j] = 0; return TRUE;
}
/* demo qaysi papkada: 1 - cstrike, 2 - cstrike_downloads, 0 - yo'q */
static int dem_where(const wchar_t *nm)
{
    wchar_t p[MAX_PATH];
    _snwprintf(p, MAX_PATH, L"%s\\cstrike\\%s.dem", g_dir, nm); p[MAX_PATH - 1] = 0;
    if (GetFileAttributesW(p) != INVALID_FILE_ATTRIBUTES) return 1;
    _snwprintf(p, MAX_PATH, L"%s\\cstrike_downloads\\%s.dem", g_dir, nm); p[MAX_PATH - 1] = 0;
    return GetFileAttributesW(p) != INVALID_FILE_ATTRIBUTES ? 2 : 0;
}
typedef struct { char n[124]; ULONGLONG t; DWORD kb, sec; } DemF;
/* .dem uzunligi (soniya): sarlavha 544 bayt, 540-baytda katalog manzili; katalogda bo'limlar (har biri 92 bayt, 76-baytda vaqt).
 * Yozilayotgan (tugallanmagan) demoda katalog yo'q - 0 */
static DWORD dem_secs(const wchar_t *path)
{
    HANDLE h = CreateFileW(path, GENERIC_READ, FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE, NULL, OPEN_EXISTING, 0, NULL);
    if (h == INVALID_HANDLE_VALUE) return 0;
    unsigned char hd[544]; DWORD rd = 0, sz = GetFileSize(h, NULL), secs = 0;
    if (ReadFile(h, hd, sizeof(hd), &rd, NULL) && rd == sizeof(hd) && !memcmp(hd, "HLDEMO", 6)) {
        LONG off = *(LONG *)(hd + 540); int cnt = 0;
        if (off > 544 && (DWORD)off + 4 <= sz && SetFilePointer(h, off, NULL, FILE_BEGIN) != INVALID_SET_FILE_POINTER && ReadFile(h, &cnt, 4, &rd, NULL) && rd == 4 && cnt > 0 && cnt < 64) {
            float tot = 0;
            for (int i = 0; i < cnt; i++) { unsigned char e[92]; if (!ReadFile(h, e, 92, &rd, NULL) || rd != 92) break; float t = *(float *)(e + 76); if (t > 0 && t < 86400) tot += t; }
            secs = (DWORD)(tot + 0.5f);
        }
    }
    CloseHandle(h);
    return secs;
}
static int dem_cmp(const void *a, const void *b) { ULONGLONG x = ((const DemF *)a)->t, y = ((const DemF *)b)->t; return x < y ? 1 : x > y ? -1 : 0; }
/* hello uchun: &dm=h<nom hex>~unixvaqt~KB,... (eng yangisi birinchi, 30 tagacha; nom hex - probel, vergul, kirill buzilmasin) */
static void dem_list(char *out, size_t cap)
{
    lstrcpynA(out, "&dm=", (int)cap);
    DemF *l = (DemF *)malloc(sizeof(DemF) * 400); int n = 0;
    if (!l) return;
    static const wchar_t *dirs[] = { L"cstrike", L"cstrike_downloads" };
    for (int d = 0; d < 2; d++) {
        wchar_t pat[MAX_PATH]; _snwprintf(pat, MAX_PATH, L"%s\\%s\\*.dem", g_dir, dirs[d]); pat[MAX_PATH - 1] = 0;
        WIN32_FIND_DATAW fd; HANDLE h = FindFirstFileW(pat, &fd);
        if (h == INVALID_HANDLE_VALUE) continue;
        do {
            if (n >= 400 || (fd.dwFileAttributes & FILE_ATTRIBUTE_DIRECTORY)) continue;
            char nm[MAX_PATH]; WideCharToMultiByte(CP_UTF8, 0, fd.cFileName, -1, nm, sizeof(nm), NULL, NULL);
            size_t ln = strlen(nm); if (ln < 5) continue; nm[ln - 4] = 0;                 /* .dem siz */
            if (!dem_name_ok(nm) || !_stricmp(nm, "xc_demoplay")) continue;   /* o'zimizning vaqtinchalik nusxa ro'yxatga chiqmasin */
            BOOL dup = FALSE; for (int i = 0; i < n; i++) if (!strcmp(l[i].n, nm)) dup = TRUE;
            if (dup) continue;
            ULONGLONG ft = ((ULONGLONG)fd.ftLastWriteTime.dwHighDateTime << 32) | fd.ftLastWriteTime.dwLowDateTime;
            lstrcpynA(l[n].n, nm, sizeof(l[n].n)); l[n].t = ft / 10000000ULL - 11644473600ULL;
            l[n].kb = (DWORD)((((ULONGLONG)fd.nFileSizeHigh << 32) | fd.nFileSizeLow) >> 10);
            { wchar_t fp[MAX_PATH]; _snwprintf(fp, MAX_PATH, L"%s\\%s\\%s", g_dir, dirs[d], fd.cFileName); fp[MAX_PATH - 1] = 0; l[n].sec = dem_secs(fp); }
            n++;
        } while (FindNextFileW(h, &fd));
        FindClose(h);
    }
    qsort(l, n, sizeof(DemF), dem_cmp);
    for (int i = 0; i < n && i < 30; i++) {
        char hx[250], e[300]; hex_enc(l[i].n, hx, sizeof(hx));
        _snprintf(e, sizeof(e), "%sh%s~%lu~%lu~%lu", i ? "," : "", hx, (unsigned long)l[i].t, (unsigned long)l[i].kb, (unsigned long)l[i].sec); e[299] = 0;
        if (strlen(out) + strlen(e) + 1 >= cap) break;
        strcat(out, e);
    }
    free(l);
}
/* (1.0.196: sprites/ ichidagi .spr ham - "Cannot continue without model sprites/rt_new/rt_new.spr")
 * Demo boshqa serverda yozilgan bo'lsa, unda o'sha serverning modellari (masalan models/rt/v_kit_sp.mdl) bor. Kompyuterda yo'q bo'lsa
 * CS "Cannot continue without model ..., disconnecting" deb demoni to'xtatadi. Menyu shuni ko'rsa "dfix" yuboradi: demodagi
 * barcha .mdl nomlarini topamiz (ro'yxat bit-bit yozilgan - 8 xil siljishda qidiramiz), yo'qlari o'rniga oddiy CS modelidan
 * vaqtinchalik nusxa qo'yamiz (cstrike_downloads). Demo tugagach / serverga ulanishda / launcher ochilganda o'chiriladi
 * (serverga kirganda haqiqiy model yuklanishiga xalaqit bermasin). Nusxalar cstrike\ ga (1.0.197), ro'yxat: cstrike\xc_dfix.txt */
static BOOL dfix_exists(const char *rel)
{
    static const wchar_t *dirs[] = { L"cstrike", L"cstrike_downloads", L"valve" };
    wchar_t w[200]; if (!MultiByteToWideChar(CP_UTF8, 0, rel, -1, w, 200)) return TRUE;
    for (wchar_t *q = w; *q; q++) if (*q == '/') *q = '\\';
    for (int i = 0; i < 3; i++) {
        wchar_t p[MAX_PATH]; _snwprintf(p, MAX_PATH, L"%s\\%s\\%s", g_dir, dirs[i], w); p[MAX_PATH - 1] = 0;
        if (GetFileAttributesW(p) != INVALID_FILE_ATTRIBUTES) return TRUE;
    }
    return FALSE;
}
static void dfix_clean_in(const wchar_t *sub)
{
    wchar_t lst[MAX_PATH]; _snwprintf(lst, MAX_PATH, L"%s\\%s\\xc_dfix.txt", g_dir, sub); lst[MAX_PATH - 1] = 0;
    HANDLE h = CreateFileW(lst, GENERIC_READ, FILE_SHARE_READ, NULL, OPEN_EXISTING, 0, NULL);
    if (h == INVALID_HANDLE_VALUE) return;
    char buf[16384]; DWORD rd = 0; ReadFile(h, buf, sizeof(buf) - 1, &rd, NULL); CloseHandle(h); buf[rd] = 0;
    for (char *ctx = NULL, *ln = strtok_s(buf, "\r\n", &ctx); ln; ln = strtok_s(NULL, "\r\n", &ctx)) {
        unsigned long sz = 0; char rel[160] = "";
        if (sscanf(ln, "%lu %159s", &sz, rel) != 2 || strstr(rel, "..") || (strncmp(rel, "models/", 7) && strncmp(rel, "sprites/", 8))) continue;
        wchar_t w[200], p[MAX_PATH]; if (!MultiByteToWideChar(CP_UTF8, 0, rel, -1, w, 200)) continue;
        for (wchar_t *q = w; *q; q++) if (*q == '/') *q = '\\';
        _snwprintf(p, MAX_PATH, L"%s\\%s\\%s", g_dir, sub, w); p[MAX_PATH - 1] = 0;
        WIN32_FILE_ATTRIBUTE_DATA fa;
        if (GetFileAttributesExW(p, GetFileExInfoStandard, &fa) && fa.nFileSizeLow == sz && !fa.nFileSizeHigh) DeleteFileW(p);   /* faqat o'zimiz qo'ygan nusxa (o'lchami mos) */
    }
    DeleteFileW(lst);
}
static void dfix_clean(void) { dfix_clean_in(L"cstrike_downloads"); dfix_clean_in(L"cstrike"); }
static int dfix_scan(const wchar_t *path, char names[][100], int nn, int cap)
{
    HANDLE h = CreateFileW(path, GENERIC_READ, FILE_SHARE_READ | FILE_SHARE_WRITE, NULL, OPEN_EXISTING, 0, NULL);
    if (h == INVALID_HANDLE_VALUE) return nn;
    DWORD sz = GetFileSize(h, NULL); if (sz > (3u << 20)) sz = 3u << 20;   /* model ro'yxati demo boshida */
    unsigned char *d = (unsigned char *)malloc(sz + 1), *b = (unsigned char *)malloc(sz + 1); DWORD rd = 0;
    if (!d || !b || !ReadFile(h, d, sz, &rd, NULL)) rd = 0;
    CloseHandle(h);
    for (int sh = 0; sh < 8 && rd > 8; sh++) {
        for (DWORD i = 0; i + 1 < rd; i++) b[i] = (unsigned char)((d[i] >> sh) | (d[i + 1] << (8 - sh)));
        DWORD L = rd - 1;
        for (DWORD i = 0; i + 7 < L; i++) {
            BOOL spr = !memcmp(b + i, "sprites/", 8);
            if (!spr && memcmp(b + i, "models/", 7)) continue;
            DWORD j = i; char nm[100]; int k = 0;
            while (j < L && k < 98) { unsigned char c = b[j]; if (c >= 'A' && c <= 'Z') c += 32; if (!(isalnum(c) || strchr("_/.-", c))) break; nm[k++] = (char)c; j++; }
            nm[k] = 0;
            if (k < 12 || strcmp(nm + k - 4, spr ? ".spr" : ".mdl") || strstr(nm, "..") || strstr(nm, "//")) continue;
            if (k > 5 && nm[k - 5] == 't' && strncmp(nm, "models/player/", 14) == 0) {   /* tashqi tekstura fayli (xxxT.mdl) - shart emas */
                const char *sl = strrchr(nm, '/'); size_t bl = strlen(sl + 1); char dn[100]; lstrcpynA(dn, nm + 14, (int)sizeof(dn)); char *q = strchr(dn, '/');
                if (q && (size_t)(q - dn) + 5 == bl) continue;
            }
            BOOL dup = FALSE; for (int x = 0; x < nn; x++) if (!strcmp(names[x], nm)) { dup = TRUE; break; }
            if (!dup && nn < cap) lstrcpynA(names[nn++], nm, 100);
            i = j;
        }
    }
    free(d); free(b);
    return nn;
}
static DWORD WINAPI dfix_thread(LPVOID arg)
{
    wchar_t *one = (wchar_t *)arg;                     /* demo nomi yoki NULL - oxirgi demolar */
    char (*names)[100] = (char (*)[100])calloc(400, 100); int nn = 0;
    if (!names) { free(one); return 0; }
    static const wchar_t *dirs[] = { L"cstrike", L"cstrike_downloads" };
    if (one) {
        for (int d = 0; d < 2; d++) { wchar_t p[MAX_PATH]; _snwprintf(p, MAX_PATH, L"%s\\%s\\%s.dem", g_dir, dirs[d], one); p[MAX_PATH - 1] = 0;
            if (GetFileAttributesW(p) != INVALID_FILE_ATTRIBUTES) { nn = dfix_scan(p, names, nn, 400); break; } }
    } else {
        for (int d = 0; d < 2; d++) {                  /* nom noma'lum (CS pleyerida tanlangan) - 24 soat ichida o'zgargan demolar */
            wchar_t pat[MAX_PATH]; _snwprintf(pat, MAX_PATH, L"%s\\%s\\*.dem", g_dir, dirs[d]); pat[MAX_PATH - 1] = 0;
            WIN32_FIND_DATAW fd; HANDLE h = FindFirstFileW(pat, &fd); int cnt = 0;
            if (h == INVALID_HANDLE_VALUE) continue;
            do { wchar_t p[MAX_PATH]; _snwprintf(p, MAX_PATH, L"%s\\%s\\%s", g_dir, dirs[d], fd.cFileName); p[MAX_PATH - 1] = 0;
                if (!(fd.dwFileAttributes & FILE_ATTRIBUTE_DIRECTORY) && cnt++ < 40) nn = dfix_scan(p, names, nn, 400); } while (FindNextFileW(h, &fd));
            FindClose(h);
        }
    }
    free(one);
    wchar_t dl[MAX_PATH], lst[MAX_PATH]; _snwprintf(dl, MAX_PATH, L"%s\\cstrike", g_dir); dl[MAX_PATH - 1] = 0;   /* cstrike_downloads ni har qanday o'yin ham qidiravermaydi */
    CreateDirectoryW(dl, NULL);
    _snwprintf(lst, MAX_PATH, L"%s\\xc_dfix.txt", dl); lst[MAX_PATH - 1] = 0;
    HANDLE lf = CreateFileW(lst, FILE_APPEND_DATA, FILE_SHARE_READ, NULL, OPEN_ALWAYS, 0, NULL);
    for (int i = 0; i < nn; i++) {
        const char *nm = names[i], *src;
        if (dfix_exists(nm)) continue;
        const char *base = strrchr(nm, '/') + 1;
        if (!strncmp(nm, "sprites/", 8)) src = "sprites\\laserbeam.spr";
        else if (!strncmp(nm, "models/player/", 14)) src = "models\\player\\gign\\gign.mdl";
        else if (!strncmp(base, "v_", 2)) src = "models\\v_knife.mdl";
        else if (!strncmp(base, "p_", 2)) src = "models\\p_knife.mdl";
        else src = "models\\w_backpack.mdl";
        wchar_t sp[MAX_PATH], w[200], dp[MAX_PATH];
        _snwprintf(sp, MAX_PATH, L"%s\\cstrike\\%S", g_dir, src); sp[MAX_PATH - 1] = 0;
        if (GetFileAttributesW(sp) == INVALID_FILE_ATTRIBUTES) { _snwprintf(sp, MAX_PATH, L"%s\\valve\\%S", g_dir, src); sp[MAX_PATH - 1] = 0; }
        if (!MultiByteToWideChar(CP_UTF8, 0, nm, -1, w, 200)) continue;
        for (wchar_t *q = w; *q; q++) if (*q == '/') *q = '\\';
        _snwprintf(dp, MAX_PATH, L"%s\\%s", dl, w); dp[MAX_PATH - 1] = 0;
        for (wchar_t *q = dp + wcslen(dl) + 1; *q; q++) if (*q == '\\') { *q = 0; CreateDirectoryW(dp, NULL); *q = '\\'; }
        if (!CopyFileW(sp, dp, TRUE)) continue;
        WIN32_FILE_ATTRIBUTE_DATA fa; if (!GetFileAttributesExW(dp, GetFileExInfoStandard, &fa)) continue;
        if (lf != INVALID_HANDLE_VALUE) { char e[200]; int L = _snprintf(e, sizeof(e), "%lu %s\r\n", (unsigned long)fa.nFileSizeLow, nm); DWORD wr; if (L > 0) WriteFile(lf, e, (DWORD)L, &wr, NULL); }
    }
    if (lf != INVALID_HANDLE_VALUE) CloseHandle(lf);
    free(names);
    return 0;
}
/* ---- Demo paneli (boshqa sborkalardagidek, o'yinchi videosi): pastda o'rtada - pauza/ijro belgisi, vaqt, chiziq, tezlik,
 * "Probel - pauza, chap/o'ng - 10 s, tepa/past - tezlik". Menyu (CEF) o'yin ustida shaffof bo'la olmaydi, shuning uchun
 * panelni launcher chizadi (REC belgisidek: fokusni olmaydi, sichqonchani o'tkazadi). Holatni o'yin konsolidan biladi:
 * menyu demo paytida "condebug" ni yoqadi (1.0.206 gacha -condebug doim edi - serverga kirishda qotirardi), konsol cstrike\qconsole.log ga yoziladi - "Playing demo from", menyu tugmalarining
 * aks-sadolari ("X CLIENT demo: 2x", "pauza", "[X CLIENT] demo seek 125"), "Completed demo" va h.k. ---- */
typedef struct { BOOL on, pause, ui; float el, rate; DWORD rt, len, seek_t, start_t; } DBar;
static DBar g_db;
static HWND g_db_w = NULL;
static int g_db_log = 0, g_db_n = 0, g_db_shown = 0;
/* 1.0.210: menyu demo holatini sayt orqali ham aytadi ("dbar" buyrug'i, ~4 s kechikish). qconsole.log ga yozilmasa ham (ba'zi kompyuterlarda
 * menyu yoqqan condebug ishlamadi - panel chiqmas, strelkalar ishlamasdi) panel va tugmalar ishlaydi. Fayldan kelgan holat aniqroq - u bo'lsa shuni olamiz */
static volatile LONG g_dx_seq = 0; static LONG g_db_lines = 0, g_db_pd = 0, g_db_chk = 0, g_db_cov = 0; static char g_db_covcls[48] = ""; static LONGLONG g_db_bytes = 0; static char g_db_lastl[80] = ""; static volatile LONG g_dx_st = 0, g_dx_rate = 100, g_dx_el = 0; static BOOL g_db_logon = FALSE;   /* tashxis: qconsole.log bormi, nechta demo tanildi, panel ko'rindimi */
static float db_now(void) { float e = g_db.el; if (!g_db.pause && g_db.rt) e += (GetTickCount() - g_db.rt) / 1000.0f * g_db.rate; if (g_db.len && e > g_db.len) e = (float)g_db.len; return e < 0 ? 0 : e; }
static void db_commit(void) { g_db.el = db_now(); g_db.rt = GetTickCount(); }
static void db_line(char *ln)
{
    DWORD t = GetTickCount(); char *p;
    /* faqat qator boshidagi belgilar: menyu yuborgan buyruqlar ham konsolga chiqadi ("[X CLIENT menyu] alias xcd_5 \"...echo X CLIENT demo: 8x\"",
     * "...echo [X CLIENT] demo stop...") - 1.0.199-203 da panel shulardan noto'g'ri tezlik olib, darhol yopilardi */
    while (*ln == ' ' || *ln == '\t' || *ln == '\r') ln++;
    if (!strncmp(ln, "[X CLIENT menyu]", 16) || ln[0] == ']') return;
    if ((p = strstr(ln, "Playing demo from "))) {
        if (g_db.on && t - g_db.seek_t < 5000) return;              /* orqaga o'tkazish: menyu demoni boshidan ochib tez o'tkazadi */
        char nm[200]; lstrcpynA(nm, p + 18, sizeof(nm));
        size_t L = strlen(nm); while (L && (nm[L - 1] == '.' || nm[L - 1] == ' ' || nm[L - 1] == '\r')) nm[--L] = 0;
        char *b = nm + L; while (b > nm && b[-1] != '/' && b[-1] != '\\') b--;
        ZeroMemory(&g_db, sizeof(g_db)); g_db.on = TRUE; g_db.rate = 1; g_db.rt = g_db.start_t = t; g_db_n++; g_db_logon = TRUE;
        wchar_t w[200]; if (MultiByteToWideChar(CP_ACP, 0, b, -1, w, 200)) {
            static const wchar_t *dirs[] = { L"cstrike", L"cstrike_downloads" };
            for (int i = 0; i < 2 && !g_db.len; i++) { wchar_t fp[MAX_PATH]; _snwprintf(fp, MAX_PATH, L"%s\\%s\\%s%s", g_dir, dirs[i], w, wcsstr(w, L".dem") ? L"" : L".dem"); fp[MAX_PATH - 1] = 0; g_db.len = dem_secs(fp); }
        }
        return;
    }
    if (!g_db.on && strstr(ln, "Demo file completely loaded") && t - g_db.start_t > 5000) {   /* zaxira: "Playing demo from" bo'lmasa */
        ZeroMemory(&g_db, sizeof(g_db)); g_db.on = TRUE; g_db.rate = 1; g_db.rt = g_db.start_t = t; g_db_n++; g_db_logon = TRUE; return;
    }
    if (!g_db.on) return;
    if ((p = strstr(ln, "X CLIENT demo")) && strncmp(ln, "[X CLIENT]", 10)) {   /* o'yin echo dagi ":" ni alohida so'z qiladi: "X CLIENT demo : 2x" (1.0.209) */
        p += 13; while (*p == ' ') p++;
        if (*p != ':') return;
        p++; while (*p == ' ') p++;
        if (!strncmp(p, "pauza", 5)) { db_commit(); g_db.pause = TRUE; }
        else { float r = (float)atof(p); if (r > 0 && r <= 16) { db_commit(); g_db.rate = r; g_db.pause = FALSE; } }
        return;
    }
    if ((p = strstr(ln, "[X CLIENT] demo seek "))) { g_db.el = (float)atof(p + 21); g_db.rt = t; g_db.seek_t = t; return; }
    if ((p = strstr(ln, "[X CLIENT] demo ui "))) { g_db.ui = p[19] == '1'; return; }
    if (strstr(ln, "[X CLIENT] demo tugadi") || strstr(ln, "[X CLIENT] demo stop")) { g_db.on = FALSE; return; }
    if (t - g_db.seek_t < 20000 || t - g_db.start_t < 8000) return;   /* orqaga o'tkazish demoni qayta ochadi (+ CS "retry") - 20 s ichidagi to'xtash qatorlari tugash emas (1.0.218) */   /* CS pleyeri ochishda "Disconnected. Demo playback stopped." yozadi */
    if (strstr(ln, "No demos listed with startdemos")) { g_db.on = FALSE; return; }   /* demo oxirigacha bordi (CS shuni yozadi) */
    if (strstr(ln, "Completed demo") || strstr(ln, "Demo playback stopped") || !strncmp(ln, "Connecting to", 13)) g_db.on = FALSE;
}
/* CS demo paytida "yozuv" tugmalari (probel, strelkalar) bog'lamaga yetib bormaydi - har biri o'yin menyusini ochadi
 * (Quake/GoldSrc qoidasi; 10211700 tashxisi: har bosishda "show"). F-tugmalar esa bog'lamaga boradi. Shuning uchun demo
 * paytida (o'yin oynasi oldinda) launcher bu tugmalarni ushlab, o'rniga menyu bog'lagan F-tugmani yuboradi:
 * probel - F6 (pauza), tepa - F8, past - F7 (tezlik), o'ng - F4, chap - F3 (10 s), END - F2 (chiqish) */
static HHOOK g_db_hk = NULL; static volatile LONG g_db_hk_on = 0;
static volatile LONG g_db_kall = 0, g_db_kon = 0, g_db_kx = 0;   /* tashxis: kuzatuvchiga kelgan tugmalar / panel yoqiq paytida / aylantirilgan */
static LRESULT CALLBACK db_kbd(int code, WPARAM w, LPARAM l)
{
    if (code == HC_ACTION) { InterlockedIncrement(&g_db_kall); if (g_db_hk_on) InterlockedIncrement(&g_db_kon); }
    if (code == HC_ACTION && g_db_hk_on) {
        KBDLLHOOKSTRUCT *k = (KBDLLHOOKSTRUCT *)l;
        if (!(k->flags & LLKHF_INJECTED)) {
            WORD to = k->vkCode == VK_SPACE ? VK_F6 : k->vkCode == VK_UP ? VK_F8 : k->vkCode == VK_DOWN ? VK_F7 : k->vkCode == VK_RIGHT ? VK_F4 : k->vkCode == VK_LEFT ? VK_F3 : (k->vkCode == VK_END || k->vkCode == VK_ESCAPE) ? VK_F2 : 0;   /* ESC ham - demodan chiqish (o'yinchilar so'rovi, 1.0.208) */
            if (to) {
                INPUT in; ZeroMemory(&in, sizeof(in)); in.type = INPUT_KEYBOARD;
                in.ki.wScan = (WORD)MapVirtualKeyW(to, 0 /* MAPVK_VK_TO_VSC */); in.ki.dwFlags = KEYEVENTF_SCANCODE | ((w == WM_KEYUP || w == WM_SYSKEYUP) ? KEYEVENTF_KEYUP : 0);
                SendInput(1, &in, sizeof(in)); InterlockedIncrement(&g_db_kx);
                return 1;                                   /* asl tugma o'yinga bormaydi (menyu ochilmaydi) */
            }
        }
    }
    return CallNextHookEx(g_db_hk, code, w, l);
}
static void db_fmt(wchar_t *o, float x) { unsigned v = (unsigned)(x + 0.5f); _snwprintf(o, 16, L"%u:%02u", v / 60, v % 60); o[15] = 0; }
static LRESULT CALLBACK db_proc(HWND h, UINT m, WPARAM w, LPARAM l)
{
    if (m == WM_PAINT) {
        PAINTSTRUCT ps; HDC wdc = BeginPaint(h, &ps); RECT r; GetClientRect(h, &r);
        int W = r.right, H = r.bottom; float k = H / 83.0f;
        HDC dc = CreateCompatibleDC(wdc); HBITMAP bm = CreateCompatibleBitmap(wdc, W, H); HGDIOBJ obm = SelectObject(dc, bm);
        HBRUSH bg = CreateSolidBrush(RGB(16, 18, 26)), bar = CreateSolidBrush(RGB(70, 74, 90)), fil = CreateSolidBrush(RGB(64, 156, 255)), wh = CreateSolidBrush(RGB(235, 238, 245));
        FillRect(dc, &r, bg);
        float el = db_now(); int x0 = (int)(16 * k), cy = (int)(22 * k);
        HGDIOBJ op = SelectObject(dc, GetStockObject(NULL_PEN)), ob = SelectObject(dc, wh);
        if (g_db.pause) { RECT a = { x0, cy - (int)(8 * k), x0 + (int)(5 * k), cy + (int)(8 * k) }, b2 = { x0 + (int)(9 * k), a.top, x0 + (int)(14 * k), a.bottom }; FillRect(dc, &a, wh); FillRect(dc, &b2, wh); }
        else { POINT tri[3] = { { x0, cy - (int)(9 * k) }, { x0, cy + (int)(9 * k) }, { x0 + (int)(14 * k), cy } }; Polygon(dc, tri, 3); }
        SelectObject(dc, ob); SelectObject(dc, op);
        HFONT fb = CreateFontW((int)(17 * k), 0, 0, 0, FW_BOLD, 0, 0, 0, DEFAULT_CHARSET, 0, 0, CLEARTYPE_QUALITY, 0, L"Segoe UI");
        HFONT fs = CreateFontW((int)(13 * k), 0, 0, 0, FW_NORMAL, 0, 0, 0, DEFAULT_CHARSET, 0, 0, CLEARTYPE_QUALITY, 0, L"Segoe UI");
        HGDIOBJ of = SelectObject(dc, fb); SetBkMode(dc, TRANSPARENT);
        wchar_t a1[16], a2[16], tt[40]; db_fmt(a1, el);
        if (g_db.len) { db_fmt(a2, (float)g_db.len); _snwprintf(tt, 40, L"%s / %s", a1, a2); } else lstrcpynW(tt, a1, 40);
        tt[39] = 0; SetTextColor(dc, RGB(235, 238, 245));
        RECT tr = { x0 + (int)(24 * k), 0, W, cy * 2 }; DrawTextW(dc, tt, -1, &tr, DT_SINGLELINE | DT_VCENTER | DT_LEFT | DT_NOPREFIX);
        SIZE ts; GetTextExtentPoint32W(dc, tt, (int)wcslen(tt), &ts);
        wchar_t sp[16]; float rt = g_db.rate; if (rt >= 1) _snwprintf(sp, 16, L"x%g", rt); else _snwprintf(sp, 16, L"x%g", rt); sp[15] = 0;
        SIZE ss; GetTextExtentPoint32W(dc, sp, (int)wcslen(sp), &ss);
        SetTextColor(dc, rt == 1 && !g_db.pause ? RGB(235, 238, 245) : RGB(64, 156, 255));
        RECT sr = { W - x0 - ss.cx, 0, W - x0, cy * 2 }; DrawTextW(dc, sp, -1, &sr, DT_SINGLELINE | DT_VCENTER | DT_LEFT | DT_NOPREFIX);
        int bx0 = tr.left + ts.cx + (int)(14 * k), bx1 = sr.left - (int)(14 * k), bh = (int)(3 * k) < 2 ? 2 : (int)(3 * k);
        if (bx1 > bx0) {
            RECT bb = { bx0, cy - bh / 2, bx1, cy - bh / 2 + bh }; FillRect(dc, &bb, bar);
            if (g_db.len) { RECT bf = bb; bf.right = bx0 + (int)((bx1 - bx0) * (el / g_db.len)); FillRect(dc, &bf, fil); }
        }
        SelectObject(dc, fs); SetTextColor(dc, RGB(150, 156, 172));
        BOOL ru = !strcmp(g_lang, "ru");
        const wchar_t *hint = ru ? L"Пробел — пауза     ← → — 10 с     ↑ ↓ — скорость     ESC — выход"
                                 : L"Probel — pauza     ← → — 10 s     ↑ ↓ — tezlik     ESC — chiqish";
        RECT hr = { 0, cy * 2 - (int)(4 * k), W, (int)(60 * k) }; DrawTextW(dc, hint, -1, &hr, DT_SINGLELINE | DT_VCENTER | DT_CENTER | DT_NOPREFIX);
        {   /* F10 - shu demoni MP4 qilib yozish: sifat va papka (menyu > Sozlamalar > Demo da o'zgartiriladi) */
            wchar_t vd[MAX_PATH] = L"", ln[MAX_PATH + 160];
            if (!vid_dir(vd)) vd[0] = 0;
            const wchar_t *q = ru ? (g_vq == 2 ? L"высокое" : g_vq == 0 ? L"низкое 720p" : L"среднее")
                                  : (g_vq == 2 ? L"yuqori" : g_vq == 0 ? L"kichik 720p" : L"o\u2018rtacha");
            if (g_rec_run) _snwprintf(ln, MAX_PATH + 160, ru ? L"\u25cf REC \u2014 F10 \u2014 стоп     Папка: %s" : L"\u25cf REC \u2014 F10 \u2014 to\u2018xtatish     Papka: %s", vd);
            else _snwprintf(ln, MAX_PATH + 160, ru ? L"F10 — сохранить в MP4     Качество: %s     Папка: %s" : L"F10 — MP4 qilib saqlash     Sifat: %s     Papka: %s", q, vd);
            ln[MAX_PATH + 159] = 0;
            SetTextColor(dc, g_rec_run ? RGB(255, 90, 90) : RGB(120, 190, 255));
            RECT vr = { x0, (int)(60 * k), W - x0, H - (int)(5 * k) };
            DrawTextW(dc, ln, -1, &vr, DT_SINGLELINE | DT_VCENTER | DT_CENTER | DT_NOPREFIX | DT_PATH_ELLIPSIS);
        }
        BitBlt(wdc, 0, 0, W, H, dc, 0, 0, SRCCOPY);
        SelectObject(dc, of); DeleteObject(fb); DeleteObject(fs);
        SelectObject(dc, obm); DeleteObject(bm); DeleteDC(dc);
        DeleteObject(bg); DeleteObject(bar); DeleteObject(fil); DeleteObject(wh);
        EndPaint(h, &ps);
        return 0;
    }
    if (m == WM_ERASEBKGND) return 1;
    if (m == WM_NCHITTEST) return HTTRANSPARENT;
    return DefWindowProcW(h, m, w, l);
}
static int proc_elev(DWORD pid)   /* 1 - administrator huquqi bilan, 0 - yo'q, -1 - bilib bo'lmadi */
{
    HANDLE p = pid ? OpenProcess(PROCESS_QUERY_LIMITED_INFORMATION, FALSE, pid) : GetCurrentProcess(), t = NULL; int r = -1;
    if (p && OpenProcessToken(p, TOKEN_QUERY, &t)) { TOKEN_ELEVATION e; DWORD n = 0; if (GetTokenInformation(t, TokenElevation, &e, sizeof(e), &n)) r = e.TokenIsElevated ? 1 : 0; CloseHandle(t); }
    if (p && pid) CloseHandle(p);
    return r;
}
/* AMD (va ba'zi boshqa) drayverlar ekranni to'liq egallagan OpenGL oynani eksklyuziv rejimga o'tkazadi - ustidagi oynalar (panel)
 * ko'rinmaydi (1.0.215 hisoboti: panel chizilgan, RX 580 da ko'rinmagan). Demo paytida o'yin oynasining eng pastki 1 qatorini kesamiz
 * (SetWindowRgn - o'yinning o'ziga tegmaydi) - drayver uni to'liq ekran deb hisoblamaydi. Demo tugagach qaytariladi */
static HWND g_db_rgn = NULL; static LONG g_db_rgnn = 0; static RECT g_db_rgnr;
/* 1.0.216 da SetWindowRgn (1 qator kesish) yetmadi - drayver oyna o'lchamiga qaraydi. 1.0.217: oynaning o'zi 1 piksel pastroq */
static void db_rgn(HWND g, BOOL on)
{
    if (on) {
        if (!g) return;
        RECT r; MONITORINFO mi = { sizeof(mi) };   /* har safar tekshiramiz: demo qayta yuklanganda (orqaga o'tkazish) o'yin oynani yana to'liq o'lchamga qaytaradi (1.0.219) */
        if (!GetWindowRect(g, &r) || !GetMonitorInfoW(MonitorFromWindow(g, MONITOR_DEFAULTTONEAREST), &mi)) return;
        if (r.left > mi.rcMonitor.left || r.top > mi.rcMonitor.top || r.right < mi.rcMonitor.right || r.bottom < mi.rcMonitor.bottom) return;   /* to'liq ekran emas */
        if (g_db_rgn != g) g_db_rgnr = r;
        if (SetWindowPos(g, NULL, r.left, r.top, r.right - r.left, r.bottom - r.top - 1, SWP_NOZORDER | SWP_NOACTIVATE | SWP_ASYNCWINDOWPOS)) { g_db_rgn = g; g_db_rgnn++; }
    } else if (g_db_rgn) {
        if (IsWindow(g_db_rgn)) SetWindowPos(g_db_rgn, NULL, g_db_rgnr.left, g_db_rgnr.top, g_db_rgnr.right - g_db_rgnr.left, g_db_rgnr.bottom - g_db_rgnr.top, SWP_NOZORDER | SWP_NOACTIVATE | SWP_ASYNCWINDOWPOS);
        g_db_rgn = NULL;
    }
}
static DWORD WINAPI dbar_thread(LPVOID arg)
{
    g_db_log = g_db_n = g_db_shown = 0;
    HANDLE proc = (HANDLE)arg; ULONGLONG off = 0; char part[600] = ""; BOOL vis = FALSE; DWORD paint_t = 0;
    /* -condebug: qconsole.log o'yin papkasining o'zida (hl.exe yonida) - 1.0.200 hisobotida cstrike\ da topilmadi (bar_log=0) */
    wchar_t lg[MAX_PATH], lg2[MAX_PATH]; _snwprintf(lg, MAX_PATH, L"%s\\qconsole.log", g_dir); lg[MAX_PATH - 1] = 0;
    _snwprintf(lg2, MAX_PATH, L"%s\\cstrike\\qconsole.log", g_dir); lg2[MAX_PATH - 1] = 0;
    ZeroMemory(&g_db, sizeof(g_db));
    /* klaviatura kuzatuvchisi faqat demo paytida (pastda): butun o'yin davomida turishi har bosishni shu oqim orqali o'tkazardi */
    WNDCLASSW wc = { 0 }; wc.lpfnWndProc = db_proc; wc.hInstance = GetModuleHandleW(NULL); wc.lpszClassName = L"XCDemoBar"; wc.hCursor = LoadCursor(NULL, IDC_ARROW);
    RegisterClassW(&wc);
    g_db_w = CreateWindowExW(WS_EX_TOPMOST | WS_EX_TOOLWINDOW | WS_EX_NOACTIVATE | WS_EX_LAYERED | WS_EX_TRANSPARENT, wc.lpszClassName, L"", WS_POPUP, 0, 0, 10, 10, NULL, NULL, wc.hInstance, NULL);
    if (g_db_w) {
        SetLayeredWindowAttributes(g_db_w, 0, 228, LWA_ALPHA);
        typedef BOOL (WINAPI *t_SWDA)(HWND, DWORD);
        t_SWDA swda = (t_SWDA)GetProcAddress(GetModuleHandleW(L"user32.dll"), "SetWindowDisplayAffinity");
        if (swda) swda(g_db_w, 0x11);                 /* F10 videosiga tushmasin */
    }
    while (g_db_w && MsgWaitForMultipleObjects(1, &proc, FALSE, 150, QS_ALLINPUT) != WAIT_OBJECT_0) {
        MSG msg; while (PeekMessageW(&msg, NULL, 0, 0, PM_REMOVE)) { TranslateMessage(&msg); DispatchMessageW(&msg); }
        HANDLE f = CreateFileW(lg, GENERIC_READ, FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE, NULL, OPEN_EXISTING, 0, NULL);
        if (f == INVALID_HANDLE_VALUE) f = CreateFileW(lg2, GENERIC_READ, FILE_SHARE_READ | FILE_SHARE_WRITE | FILE_SHARE_DELETE, NULL, OPEN_EXISTING, 0, NULL);
        if (f != INVALID_HANDLE_VALUE) {
            g_db_log = 1;
            LARGE_INTEGER sz; if (GetFileSizeEx(f, &sz)) {
                if ((ULONGLONG)sz.QuadPart < off) { off = 0; part[0] = 0; }
                if (off == 0 && sz.QuadPart > 65536) off = sz.QuadPart - 65536;
                while ((ULONGLONG)sz.QuadPart > off) {
                    char buf[4096]; DWORD rd = 0; LARGE_INTEGER o; o.QuadPart = (LONGLONG)off;
                    if (!SetFilePointerEx(f, o, NULL, FILE_BEGIN) || !ReadFile(f, buf, sizeof(buf) - 1, &rd, NULL) || !rd) break;
                    off += rd; buf[rd] = 0; g_db_bytes += rd;
                    for (DWORD i = 0; i < rd; i++) {
                        size_t L = strlen(part);
                        if (buf[i] == '\n' || buf[i] == 0) { g_db_lines++; if (strstr(part, "Playing demo")) { g_db_pd++; lstrcpynA(g_db_lastl, part, sizeof(g_db_lastl)); } db_line(part); part[0] = 0; }
                        else if (L + 1 < sizeof(part)) { part[L] = buf[i]; part[L + 1] = 0; }
                    }
                }
            }
            CloseHandle(f);
        }
        { static LONG seen = 0; LONG sq = g_dx_seq;
          if (sq != seen) { seen = sq; DWORD t = GetTickCount(); LONG st = g_dx_st;
            if (st == 0) { if (g_db.on && t - g_db.start_t > 3000) g_db.on = FALSE; }
            else {
                if (!g_db.on) { ZeroMemory(&g_db, sizeof(g_db)); g_db.on = TRUE; g_db.rate = 1; g_db.rt = g_db.start_t = t; g_db_n++; g_db_logon = FALSE; }
                if (!g_db_logon) { g_db.el = (float)g_dx_el; g_db.rt = t; g_db.pause = st == 2; if (g_dx_rate > 0) g_db.rate = g_dx_rate / 100.0f; }
            } } }
        { static DWORD on_t = 0; static int sent = 0;   /* tashxis (1.0.211): demo boshlanganidan 15 s keyin panel nega ko'rinmayotgani - bir marta */
          if (!g_db.on && !g_dx_seq) on_t = 0; else if (!on_t) on_t = GetTickCount();
          else if (!sent && GetTickCount() - on_t > 15000) {
              sent = 1; HWND g = game_window(), fg = GetForegroundWindow(); DWORD fp = 0; char cls[64] = "", raw[400];
              if (fg) { GetWindowThreadProcessId(fg, &fp); GetClassNameA(fg, cls, sizeof(cls)); }
              RECT gr = { 0 }; if (g) GetWindowRect(g, &gr);
              _snprintf(raw, sizeof(raw), "bar15 kall=%ld kon=%ld kx=%ld elev=%d/%d on=%d lines=%ld pd=%ld bytes=%ld vis=%d ui=%d g=%d fg=%d fgpid=%d fgcls=%s ico=%d grect=%ldx%ld logon=%d dx=%ld log=%d hk=%d gpid=%lu",
                  (long)g_db_kall, (long)g_db_kon, (long)g_db_kx, proc_elev(0), proc_elev(g_game_pid), g_db.on, g_db_lines, g_db_pd, (long)g_db_bytes, vis, g_db.ui, g != NULL, fg == g, fp == g_game_pid, cls, g ? IsIconic(g) : -1, gr.right - gr.left, gr.bottom - gr.top, g_db_logon, (long)g_dx_seq, g_db_log, g_db_hk != NULL, g_game_pid);
              raw[sizeof(raw) - 1] = 0; url_escape(g_probx, sizeof(g_probx), raw); prob_send("demo_bar", 0); g_probx[0] = 0;
          } }
        if (g_db.on && !g_db_hk) g_db_hk = SetWindowsHookExW(WH_KEYBOARD_LL, db_kbd, GetModuleHandleW(NULL), 0);
        else if (!g_db.on && g_db_hk) { InterlockedExchange(&g_db_hk_on, 0); UnhookWindowsHookEx(g_db_hk); g_db_hk = NULL; }
        HWND g = game_window();
        /* o'yin jarayonining istalgan oynasi oldinda bo'lsa (asosiy oyna yoki NextClient menyusi oynasi) - 1.0.210 gacha faqat eng katta oyna edi */
        HWND fgw = GetForegroundWindow(); DWORD fgp = 0; if (fgw) GetWindowThreadProcessId(fgw, &fgp);
        BOOL want = g_db.on && !g_db.ui && g && (fgw == g || (fgp && fgp == g_game_pid)) && !IsIconic(g);
        InterlockedExchange(&g_db_hk_on, want ? 1 : 0);
        if (want) db_rgn(g, TRUE); else if (!g_db.on) db_rgn(NULL, FALSE);
        if (want && !vis) {
            MONITORINFO mi = { sizeof(mi) }; GetMonitorInfoW(MonitorFromWindow(g, MONITOR_DEFAULTTOPRIMARY), &mi);
            int mh = mi.rcMonitor.bottom - mi.rcMonitor.top; float k = mh / 1080.0f; if (k < 1.0f) k = 1.0f;   /* kichik ekranda ham yozuvlar o'qiladigan (o'yinchi: "yozuvlari ko'rinmay qolgan") */
            int W = (int)(840 * k), H = (int)(114 * k), x = (mi.rcMonitor.left + mi.rcMonitor.right - W) / 2, y = mi.rcMonitor.bottom - H - (int)(80 * k);
            SetWindowRgn(g_db_w, CreateRoundRectRgn(0, 0, W + 1, H + 1, (int)(14 * k), (int)(14 * k)), FALSE);
            SetWindowPos(g_db_w, HWND_TOPMOST, x, y, W, H, SWP_NOACTIVATE | SWP_SHOWWINDOW);
            vis = TRUE; g_db_shown++;
        } else if (!want && vis) { ShowWindow(g_db_w, SW_HIDE); vis = FALSE; }
        if (vis && GetTickCount() - paint_t > 250) {
            paint_t = GetTickCount(); InvalidateRect(g_db_w, NULL, FALSE);
            /* o'yin (chegarasiz oyna / "doim ustida") panelni yopib qo'ymasin - har 250 ms qayta eng ustiga (1.0.205 dan keyin panel chizilardi, lekin ko'rinmasdi) */
            SetWindowPos(g_db_w, HWND_TOPMOST, 0, 0, 0, 0, SWP_NOMOVE | SWP_NOSIZE | SWP_NOACTIVATE | SWP_SHOWWINDOW);
            RECT br; if (GetWindowRect(g_db_w, &br)) {   /* tashxis: z-tartibda panel ustida uni yopadigan ko'rinadigan oyna bormi */
                g_db_chk++; HWND cv = NULL; int guard = 0;
                for (HWND h = GetWindow(g_db_w, GW_HWNDPREV); h && guard < 400; h = GetWindow(h, GW_HWNDPREV), guard++) {
                    RECT r, x; if (IsWindowVisible(h) && !IsIconic(h) && GetWindowRect(h, &r) && IntersectRect(&x, &r, &br)) { cv = h; break; } }
                if (cv) { g_db_cov++; GetClassNameA(cv, g_db_covcls, sizeof(g_db_covcls)); } }
        }
    }
    db_rgn(NULL, FALSE);
    InterlockedExchange(&g_db_hk_on, 0);
    if (g_db_hk) { UnhookWindowsHookEx(g_db_hk); g_db_hk = NULL; }
    if (g_db_w) { DestroyWindow(g_db_w); g_db_w = NULL; }
    if (g_db_n || g_dx_seq || g_db_pd) { char raw[300]; _snprintf(raw, sizeof(raw), "bar_log=%d_demos=%d_shown=%d rgn=%ld kall=%ld kon=%ld kx=%ld chk=%ld cov=%ld covcls=%s lines=%ld pd=%ld bytes=%ld dx=%ld last=%s", g_db_log, g_db_n, g_db_shown, g_db_rgnn, (long)g_db_kall, (long)g_db_kon, (long)g_db_kx, g_db_chk, g_db_cov, g_db_covcls, g_db_lines, g_db_pd, (long)g_db_bytes, (long)g_dx_seq, g_db_lastl); raw[sizeof(raw) - 1] = 0; url_escape(g_probx, sizeof(g_probx), raw); g_probx[sizeof(g_probx) - 1] = 0; prob_send("demo_bar", 3000); }
    CloseHandle(proc);
    return 0;
}
static DWORD WINAPI dplay_close_th(LPVOID unused)
{
    (void)unused;
    DWORD pid = g_game_pid; if (!pid) return 0;
    HANDLE p = OpenProcess(SYNCHRONIZE | PROCESS_TERMINATE, FALSE, pid);
    HWND g = game_window();
    if (g) PostMessageW(g, WM_CLOSE, 0, 0);                     /* avval o'yinni oddiy yopamiz */
    if (p) { if (WaitForSingleObject(p, 6000) == WAIT_TIMEOUT) TerminateProcess(p, 0); CloseHandle(p); }
    return 0;
}
/* menyu > Demo > "Papkani tanlash": MP4 lar qayerga saqlanishi. Tanlov xclient.ini ga, yangi yo'l va ro'yxat saytga */
static volatile LONG g_vdir_busy = 0;
static int CALLBACK vdir_cb(HWND h, UINT m, LPARAM l, LPARAM data)
{
    (void)l;
    if (m == BFFM_INITIALIZED) { SendMessageW(h, BFFM_SETSELECTIONW, TRUE, data); SetForegroundWindow(h); }
    return 0;
}
static void vdir_report(void)
{
    char *dm = (char *)malloc(3200), *url = (char *)malloc(3600);
    if (dm && url) {
        vid_list(dm, 3200);
        _snprintf(url, 3600, XC_SITE "xc_api.php?a=vadd&t=vd&d=%s%s", g_id, dm); url[3599] = 0;
        free(http_get(url, NULL));
    }
    free(dm); free(url);
}
static DWORD WINAPI vdir_thread(LPVOID arg)
{
    int reset = (int)(INT_PTR)arg;
    wchar_t ini[MAX_PATH]; ini_path(ini);
    if (reset) WritePrivateProfileStringW(L"x", L"vdir", NULL, ini);
    else {
        CoInitializeEx(NULL, COINIT_APARTMENTTHREADED);
        wchar_t cur[MAX_PATH] = L"", pick[MAX_PATH] = L"";
        vid_dir(cur);
        game_minimize_for_shell();
        BOOL ru = !strcmp(g_lang, "ru");
        BROWSEINFOW bi = { 0 };
        bi.pszDisplayName = pick;
        bi.lpszTitle = ru ? L"X CLIENT — папка для MP4 видео (F10)" : L"X CLIENT — MP4 videolar (F10) saqlanadigan papka";
        bi.ulFlags = BIF_RETURNONLYFSDIRS | BIF_NEWDIALOGSTYLE;
        bi.lpfn = vdir_cb; bi.lParam = (LPARAM)cur;
        PIDLIST_ABSOLUTE id = SHBrowseForFolderW(&bi);
        if (id) {
            if (SHGetPathFromIDListW(id, pick) && pick[0] && wcslen(pick) < MAX_PATH - 40) {
                DWORD at = GetFileAttributesW(pick);
                if (at != INVALID_FILE_ATTRIBUTES && (at & FILE_ATTRIBUTE_DIRECTORY)) WritePrivateProfileStringW(L"x", L"vdir", pick, ini);
            }
            CoTaskMemFree(id);
        }
        CoUninitialize();
    }
    vdir_report();
    InterlockedExchange(&g_vdir_busy, 0);
    return 0;
}
static void vid_exec(const char *line)
{
    if (!strncmp(line, "dplay ", 6)) {                          /* "dplay <nom hex>" */
        char hx[260] = "", nm[130] = ""; sscanf(line + 6, "%259s", hx);
        if (!hex_dec(hx, nm, sizeof(nm)) || !dem_name_ok(nm)) return;
        wchar_t w[130]; if (!MultiByteToWideChar(CP_UTF8, 0, nm, -1, w, 130)) return; w[129] = 0;
        if (!dem_where(w)) return;
        lstrcpynW(g_dplay, w, 130);
        HANDLE th = CreateThread(NULL, 0, dplay_close_th, NULL, 0, NULL); if (th) CloseHandle(th);
        return;
    }
    if (!strncmp(line, "dfix ", 5)) {                           /* "dfix <nom hex>" yoki "dfix -" */
        char hx[260] = "", nm[130] = ""; wchar_t *w = NULL; sscanf(line + 5, "%259s", hx);
        if (strcmp(hx, "-") && hex_dec(hx, nm, sizeof(nm)) && dem_name_ok(nm) && (w = (wchar_t *)calloc(130, sizeof(wchar_t))) && !MultiByteToWideChar(CP_UTF8, 0, nm, -1, w, 129)) { free(w); w = NULL; }
        HANDLE th = CreateThread(NULL, 0, dfix_thread, w, 0, NULL); if (th) CloseHandle(th); else free(w);
        return;
    }
    if (!strncmp(line, "dclean", 6)) { dfix_clean(); return; }
    if (!strncmp(line, "nsrv ", 5)) { char a[80] = ""; sscanf(line + 5, "%79s", a); net_set_server(a); return; }   /* menyu: shu serverga ulandi ("-" - chiqdi) */
    char c[8] = "", n[24] = "", tk[40] = ""; int fa = 0, fb = 0;
    if (sscanf(line, "%7s %23s %d %d", c, n, &fa, &fb) < 1) return;
    if (!strcmp(c, "share") || !strcmp(c, "utg")) sscanf(line, "%*s %*s %39s", tk);
    /* menyudagi havolalar: o'yinchining brauzerida ochiladi. Faqat shu yerda yozilgan manzillar (menyu ixtiyoriy manzil ocha olmaydi) */
    if (!strcmp(c, "usite") || !strcmp(c, "uapk") || !strcmp(c, "utg")) {
        char u[160];
        if (!strcmp(c, "usite")) lstrcpynA(u, "https://cssborka.uz/xclient/", sizeof(u));
        else if (!strcmp(c, "uapk")) lstrcpynA(u, "https://github.com/jamic2922220-alt/cssborka.uz-mobile/releases/latest/download/CS16-boosttop.apk", sizeof(u));
        else {
            if (strlen(n) != 6 || strspn(n, "0123456789") != 6 || strlen(tk) < 5 || strspn(tk, "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_") != strlen(tk)) return;
            _snprintf(u, sizeof(u), "https://t.me/%s?start=%s", tk, n); u[sizeof(u) - 1] = 0;
        }
        game_minimize_for_shell(); ShellExecuteA(NULL, "open", u, NULL, NULL, SW_SHOWNORMAL);
        return;
    }
    if (!strcmp(c, "clip")) { if (g_buf_run) InterlockedExchange(&g_clip_req, 1); return; }
    if (!strcmp(c, "conn")) { game_on_connect(fa); return; }
    if (!strcmp(c, "dbar")) {                          /* menyu: demo holati - "dbar - <0 tugadi|1 ijro|2 pauza> <tezlik*100> <soniya>" */
        int el = 0; sscanf(line, "%*s %*s %*d %*d %d", &el);
        if (fa < 0 || fa > 2 || fb < 0 || fb > 1600 || el < 0 || el > 86400) return;
        InterlockedExchange(&g_dx_st, fa); InterlockedExchange(&g_dx_rate, fb); InterlockedExchange(&g_dx_el, el); InterlockedIncrement(&g_dx_seq);
        return;
    }
    if (!strcmp(c, "lan")) { lan_scan(); return; }
    if (!strcmp(c, "relay")) { relay_cmd(fa == 1); return; }   /* menyu: o'z serverini internetga ochish (1) / yopish (0) */
    if (!strcmp(c, "classic")) { classic_link(); HWND g = game_window(); if (g) { InterlockedExchange(&g_go_classic, 1); PostMessageW(g, WM_CLOSE, 0, 0); } return; }
    if (!strcmp(c, "relaunch")) { HWND g = game_window(); if (g) { InterlockedExchange(&g_game_relaunch, 1); PostMessageW(g, WM_CLOSE, 0, 0); } return; }   /* o'yin o'zi yopiladi (sozlamalar saqlanadi), launcher yangi sozlama bilan qayta ochadi */
    if (!strcmp(c, "fw")) { fw_fix(); return; }      /* menyu: LAN server ochilyapti - firewall ruxsati */   /* menyu: LAN bo'limi ochildi */   /* menyu: serverga to'liq ulandi (1 - oynani tepaga, 2 - ikonka miltillasin) */   /* menyu: avtomatik klip (3+ kill) */
    if (!strcmp(c, "opt")) {                           /* menyuda bufer/mikrofon o'zgardi */
        rec_quality(); g_rb = 0; g_buf_want = 0;
        if (!g_rb) buf_stop(); else PostThreadMessageW(g_hk_tid, WM_REC_STATE, 100, 0);
        return;
    }
    if (!strcmp(c, "vdir") || !strcmp(c, "vdrst")) {   /* MP4 papkasini tanlash / standartga qaytarish */
        if (InterlockedCompareExchange(&g_vdir_busy, 1, 0)) return;
        HANDLE th = CreateThread(NULL, 0, vdir_thread, (LPVOID)(INT_PTR)(c[2] == 'r'), 0, NULL);
        if (th) CloseHandle(th); else InterlockedExchange(&g_vdir_busy, 0);
        return;
    }
    wchar_t dir[MAX_PATH], f[MAX_PATH], wn[24];
    if (c[0] == 's' && (!strcmp(c, "sopen") || !strcmp(c, "sdel") || !strcmp(c, "sfold"))) {   /* F11 skrinshotlar */
        if (!shot_dir(dir)) return;
        if (!strcmp(c, "sfold")) { game_minimize_for_shell(); ShellExecuteW(NULL, L"open", dir, NULL, NULL, SW_SHOWNORMAL); return; }
        if (!shot_name_ok(n)) return;                  /* faqat o'zimiz saqlagan nomlar */
        MultiByteToWideChar(CP_UTF8, 0, n, -1, wn, 24);
        _snwprintf(f, MAX_PATH - 2, L"%s\\%s.jpg", dir, wn); f[MAX_PATH - 3] = 0;
        if (GetFileAttributesW(f) == INVALID_FILE_ATTRIBUTES) return;
        if (!strcmp(c, "sopen")) { game_minimize_for_shell(); ShellExecuteW(NULL, L"open", f, NULL, NULL, SW_SHOWNORMAL); }
        else { size_t L = wcslen(f); f[L + 1] = 0;     /* Savatga */
            SHFILEOPSTRUCTW op = { 0 }; op.wFunc = FO_DELETE; op.pFrom = f;
            op.fFlags = FOF_ALLOWUNDO | FOF_NOCONFIRMATION | FOF_SILENT | FOF_NOERRORUI;
            SHFileOperationW(&op); }
        return;
    }
    if (!vid_dir(dir)) return;
    if (!strcmp(c, "folder")) { game_minimize_for_shell(); ShellExecuteW(NULL, L"open", dir, NULL, NULL, SW_SHOWNORMAL); return; }
    if (!vid_name_ok(n)) return;                       /* faqat o'zimiz yozgan nomlar - boshqa fayllarga tegilmaydi */
    MultiByteToWideChar(CP_UTF8, 0, n, -1, wn, 24);
    _snwprintf(f, MAX_PATH - 2, L"%s\\%s.mp4", dir, wn); f[MAX_PATH - 3] = 0;
    if (GetFileAttributesW(f) == INVALID_FILE_ATTRIBUTES) return;
    if (!strcmp(c, "open")) { game_minimize_for_shell(); ShellExecuteW(NULL, L"open", f, NULL, NULL, SW_SHOWNORMAL); }
    else if (!strcmp(c, "edit")) editor_open(f);
    else if (!strcmp(c, "share") && strlen(tk) == 32 && strspn(tk, "0123456789abcdef") == 32) {
        ShareJob *j = (ShareJob *)calloc(1, sizeof(ShareJob));
        if (!j) return;
        lstrcpynW(j->f, f, MAX_PATH); lstrcpynA(j->tk, tk, sizeof(j->tk));
        InterlockedIncrement(&g_share_busy);
        HANDLE th = CreateThread(NULL, 0, share_thread, j, 0, NULL);
        if (th) CloseHandle(th); else { InterlockedDecrement(&g_share_busy); free(j); }
    }
    else if (!strcmp(c, "del")) {                      /* Savatga - adashib o'chirilsa qaytarish mumkin */
        size_t L = wcslen(f); f[L + 1] = 0;
        SHFILEOPSTRUCTW op = { 0 }; op.wFunc = FO_DELETE; op.pFrom = f;
        op.fFlags = FOF_ALLOWUNDO | FOF_NOCONFIRMATION | FOF_SILENT | FOF_NOERRORUI;
        SHFileOperationW(&op);
    }
    else if (!strcmp(c, "trim") && fb > fa && fa >= 0) {   /* kesish: yangi fayl, asli qoladi */
        wchar_t out[MAX_PATH]; const wchar_t *src[1] = { f }; LONGLONG dur = 0;
        if (!rec_load() || FAILED(rf.MFStartup(0x00020070, 0))) return;
        BOOL ok = vid_newpath(out) && remux(src, 1, out, (LONGLONG)fa * 10000000, (LONGLONG)fb * 10000000, &dur);
        rf.MFShutdown();
        if (ok) { vid_report(out, (unsigned)(dur / 10000000)); PostThreadMessageW(g_hk_tid, WM_REC_STATE, 6, 0); }
        else PostThreadMessageW(g_hk_tid, WM_REC_STATE, 3, 0);
    }
}
static DWORD WINAPI vid_poll_thread(LPVOID unused)
{
    (void)unused;
    char url[200];
    _snprintf(url, sizeof(url), XC_SITE "xc_api.php?a=vpoll&d=%s", g_id); url[sizeof(url) - 1] = 0;
    CoInitializeEx(NULL, COINIT_MULTITHREADED);
    while (WaitForSingleObject(g_vp_stop, 4000) == WAIT_TIMEOUT) {
        char *r = http_get(url, NULL);
        if (!r) continue;
        for (char *ctx = NULL, *ln = strtok_s(r, "\r\n", &ctx); ln; ln = strtok_s(NULL, "\r\n", &ctx)) vid_exec(ln);
        free(r);
    }
    CoUninitialize();
    return 0;
}

static void rec_session_begin(DWORD game_pid)
{
    g_vp_stop = CreateEventW(NULL, TRUE, FALSE, NULL);
    if (g_vp_stop) g_vp_th = CreateThread(NULL, 0, vid_poll_thread, NULL, 0, NULL);
    g_game_pid = game_pid; g_rec_saved = 0; g_rec_last[0] = 0; g_rec_wnd = NULL;
    g_hk_th = CreateThread(NULL, 0, rec_hotkey_thread, NULL, 0, &g_hk_tid);
}

/* o'yin yopildi: yozilayotgan bo'lsa saqlaymiz; yangi video bo'lsa papkani ochib, faylni belgilaymiz */
static void rec_session_end(void)
{
    if (g_vp_th) { SetEvent(g_vp_stop); WaitForSingleObject(g_vp_th, 15000); CloseHandle(g_vp_th); g_vp_th = NULL; }
    if (g_vp_stop) { CloseHandle(g_vp_stop); g_vp_stop = NULL; }
    g_buf_want = FALSE;
    buf_stop();
    InterlockedExchange(&g_rec_run, 0);
    if (g_rec_th) { WaitForSingleObject(g_rec_th, 30000); CloseHandle(g_rec_th); g_rec_th = NULL; }
    for (int i = 0; i < 300 && g_clip_busy > 0; i++) Sleep(100);        /* klip birlashtirilayotgan bo'lsa - kutamiz */
    for (int i = 0; i < 1800 && g_share_busy > 0; i++) Sleep(100);      /* klip saytga yuklanayotgan bo'lsa - 3 daqiqagacha (qolganini menyu 30 daqiqadan keyin qayta ulashishga beradi) */
    if (g_hk_th) { PostThreadMessageW(g_hk_tid, WM_QUIT, 0, 0); WaitForSingleObject(g_hk_th, 3000); CloseHandle(g_hk_th); g_hk_th = NULL; }
    if (g_buf_dir[0]) {                                                  /* vaqtinchalik bo'laklar */
        for (int i = 0; i < BUF_SEGS; i++) { wchar_t p[MAX_PATH]; _snwprintf(p, MAX_PATH, L"%s\\s%d.mp4", g_buf_dir, i); p[MAX_PATH - 1] = 0; DeleteFileW(p); }
        RemoveDirectoryW(g_buf_dir);
    }
    if (g_rec_saved && g_rec_last[0]) {
        wchar_t args[MAX_PATH + 16];
        _snwprintf(args, MAX_PATH + 16, L"/select,\"%s\"", g_rec_last); args[MAX_PATH + 15] = 0;
        ShellExecuteW(NULL, L"open", L"explorer.exe", args, NULL, SW_SHOWNORMAL);
    }
    for (int i = 0; i < 50 && g_shot_busy; i++) Sleep(100);
    if (g_shot_saved && !g_rec_saved) { wchar_t d[MAX_PATH]; if (shot_dir(d)) ShellExecuteW(NULL, L"open", d, NULL, NULL, SW_SHOWNORMAL); }   /* F11 skrinshotlar papkasi */
    InterlockedExchange(&g_shot_saved, 0);
}
