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

## boost-top sayt fayllari (bt-lower1)
- Tahrir faqat o'qiladigan manbada: `web/boost-top/bt-lower1.js`, `web/boost-top/bt-lower1.css`.
- Har tahrirdan keyin `bash web/boost-top/build.sh` - saytga `web/boost-top/dist/` dagi o'qib bo'lmaydigan (obfuscated) JS va siqilgan CSS qo'yiladi (deploy URL: `.../web/boost-top/dist/bt-lower1.js|css`).
