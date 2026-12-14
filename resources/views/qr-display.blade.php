<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>QR Absensi</title>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
  <style>
    :root { --green: #1e7b34; --dark: #0f3d1a; }
    * { box-sizing: border-box; }
    body {
      margin: 0; min-height: 100vh; display: grid; place-items: center;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      background: linear-gradient(160deg, var(--green), var(--dark)); color: #fff;
    }
    main { text-align: center; padding: 24px; }
    h1 { margin: 0 0 4px; font-size: 1.9rem; }
    .sub { margin: 0 0 28px; opacity: .8; letter-spacing: .08em; text-transform: uppercase; font-size: .85rem; }
    .card { display: inline-block; background: #fff; padding: 20px; border-radius: 20px; box-shadow: 0 16px 40px rgba(0,0,0,.3); }
    #qr { width: 300px; height: 300px; }
    .bar { width: 340px; max-width: 80vw; height: 8px; margin: 24px auto 10px; background: rgba(255,255,255,.25); border-radius: 8px; overflow: hidden; }
    #fill { height: 100%; width: 100%; background: #fff; transition: width 1s linear; }
    #info { margin: 0; opacity: .9; }
    .hint { margin-top: 20px; opacity: .75; font-size: .95rem; }
  </style>
</head>
<body>
  <main>
    <h1>Absensi Karyawan</h1>
    <p class="sub">Kejaksaan Negeri Depok</p>
    <div class="card"><div id="qr"></div></div>
    <div class="bar"><div id="fill"></div></div>
    <p id="info">Memuat kode...</p>
    <p class="hint">Buka aplikasi Absensi, tekan Absen Masuk atau Pulang, lalu pindai kode ini.</p>
  </main>

  <script>
    var key = new URLSearchParams(location.search).get('key') || '';
    var current = '';
    var qrBox = document.getElementById('qr');
    var fill = document.getElementById('fill');
    var info = document.getElementById('info');

    function render(text) {
      qrBox.innerHTML = '';
      new QRCode(qrBox, { text: text, width: 300, height: 300, correctLevel: QRCode.CorrectLevel.M });
    }

    function tick() {
      fetch('/qr-display/token?key=' + encodeURIComponent(key), { cache: 'no-store' })
        .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
        .then(function (d) {
          if (d.payload !== current) { current = d.payload; render(d.payload); }
          fill.style.width = (d.expires_in / d.ttl * 100) + '%';
          info.textContent = 'Kode berganti dalam ' + d.expires_in + ' detik';
        })
        .catch(function () { info.textContent = 'Tidak dapat memuat kode. Periksa kunci akses dan koneksi.'; });
    }

    tick();
    setInterval(tick, 1000);
  </script>
</body>
</html>