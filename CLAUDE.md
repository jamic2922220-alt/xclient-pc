# X CLIENT - qoidalar

## Demo pleyer (QULFLANGAN - ishlayapti, buzmang)
Demo pleyer (pastki panel, strelkalar, ESC, tezliklar 0.1x-8x, 10 s orqaga/oldinga) 10214100 menyu
va launcher 1.0.219 da to'liq ishlaydi. Unga tegadigan har qanday o'zgarishdan keyin:

- `node tests/menu/demoplay.js` (yoki `bash tests/menu/run.sh`) - PASS bo'lishi shart.
- Quyidagilarni o'chirmang/o'zgartirmang:
  - xc.js: `demFile` (nuqtali demo nomlariga .dem), `dbarSync`/`dbar` vcmd kanali,
    `DEMO_SEEK_GO` (orqaga o'tkazish "Demo file completely loaded" dan 4.5 s keyin),
    "No demos listed with startdemos" -> demo tugadi (6 s kechikkan tekshiruv), `DEMO_SP`/`DEMO_1`.
  - xc_rec.c: `db_rgn` (AMD: o'yin oynasini 1 px kichraytirish - panel ko'rinsin, har siklda),
    HWND_TOPMOST har 250 ms, site `dbar` buyrug'i, `demo_bar` hisoboti.
  - xc_api.php: vcmd ro'yxatida `dbar`, prob ro'yxatida `demo_bar`.

## Launcher<->server HMAC imzo (ISHLAYAPTI, buzmang) - 1.0.235 dan
- Launcher xc_api.php so'rovlariga `&ts=&sig=` qo'shadi: `sig = HMAC-SHA256(secret, "a|d|ts")`.
  - `xclient_launcher.c`: mustaqil SHA-256/HMAC (`hmac_sha256_hex`, `sha256_*`) - CryptoAPI EMAS (eski Windows'da ishlamasdi). `xc_sign()`/`url_param()` imzoni `http_get`/`http_post` markazida qo'shadi; `surl[9216]` - uzun hello URL (url[9000]) sig'ishi uchun (kichik bo'lsa imzo o'tkazib yuboriladi!).
  - Sir: `XC_SIG_SECRET` - rasmiy build ichida, CI `xc_ver.h` ga GitHub Secret `XCLIENT_SIG_SECRET` dan yozadi; ochiq kodda bo'sh. Server: `xc_data/config.php` ichida `apisig_secret` (ikkisi BIR XIL bo'lishi shart). `openssl rand -hex 32`.
  - `xc_api.php`: `apisig_ok()` imzoni tekshiradi; hozir FAQAT-LOG (`apisig_stat` da ok/no sanaydi) - imzosiz ham QABUL qilinadi, eski clientlar buzilmasin. 3-bosqich (imzosizni rad etish) faqat ko'pchilik yangilangach yoqiladi.
- SHA-256 ni o'zgartirsangiz - openssl/php `hash_hmac('sha256',...)` bilan baytma-bayt mos bo'lishi SHART (tekshirilgan).

## boost-top sayt/server kodi - YOPIQ repoda
- Sayt (bt-lower1) va server (xauth/*.php) kodi endi bu ochiq repoda EMAS, yopiq `jamic2922220-alt/boost-top-site` reposida. Bu yerdan `web/boost-top/` olib tashlangan.
- Sayt o'zgarishi kerak bo'lsa: `boost-top-site` reposida ishlanadi (manba `bt-lower1.js/css`, `bash build.sh` -> `dist/`, `xauth/*.php`), push qilinadi.
- Deploy: server o'sha yopiq reponi deploy key bilan klonlagan (`/var/www/boost_top_co_usr/data/boost-top-src`). Push'dan keyin foydalanuvchi serverda `bash /root/bt-deploy.sh` ishga tushiradi - u `git pull`, dist/xauth nusxalash, `v=` oshirish va kesh tozalashni o'zi qiladi (token hech qayerda yo'q).
- Launcher (xclient) kodi shu ochiq repoda qoladi.
