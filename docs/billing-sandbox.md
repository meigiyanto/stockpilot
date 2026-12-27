# Runbook: membuktikan billing di Midtrans Sandbox

Runbook ini untuk membuktikan checkout plan berbayar StockPilot terhadap
Midtrans Sandbox sungguhan. Sampai runbook ini dijalankan, status billing
adalah: checkout teruji dengan HTTP fake di test otomatis, **belum**
terbukti terhadap sandbox atau live Midtrans.

Referensi resmi Midtrans:

- Akun, environment, dan Access Keys:
  https://docs.midtrans.com/docs/midtrans-account
- HTTP notification / webhook:
  https://docs.midtrans.com/docs/https-notification-webhooks
- Kartu dan simulator pembayaran sandbox:
  https://docs.midtrans.com/docs/testing-payment-on-sandbox

## Aturan kunci

- Kunci sandbox hanya diisi di berkas `.env` pada mesin yang menjalankan
  server. Kunci tidak pernah dikirim lewat chat, tidak di-commit, dan
  tidak ditempel ke laporan atau tangkapan layar.
- Ada dua klon yang berbeda: klon di workspace asisten
  (`~/workspace/projects/stockpilot-audit-main`) dan klon di perangkat
  pengguna. Isi `.env` hanya pada klon yang servernya benar-benar
  dijalankan untuk pengujian ini.
- Sandbox dan Production punya kunci dan pengaturan terpisah. Pastikan
  environment dashboard menunjukkan **Sandbox** sebelum menyalin kunci
  atau mengubah URL notifikasi.

## 1. Ambil kunci sandbox

1. Masuk ke Merchant Administration Portal (MAP) Midtrans, lalu alihkan
   dropdown **Environment** di kiri atas ke **Sandbox**
   (dashboard sandbox: `dashboard.sandbox.midtrans.com`).
2. Buka **Settings > Access Keys**.
3. Catat tiga nilai sandbox: **Server Key**, **Signature Secret Key**,
   dan **Client Key**. Server Key dan Signature Secret Key bersifat
   rahasia; Signature Secret Key dipakai memverifikasi notifikasi dan
   bisa berbeda dari Server Key.

Hasil yang diharapkan: tiga kunci sandbox tersedia, belum ada yang
dibagikan ke mana pun.

## 2. Isi `.env` di klon yang dijalankan

Di folder klon yang akan dijalankan servernya:

```bash
cp .env.example .env   # hanya bila .env belum ada
php artisan key:generate
```

Lalu isi empat variabel ini di `.env` (nilai dari langkah 1):

```dotenv
MIDTRANS_SERVER_KEY=<server key sandbox>
MIDTRANS_SIGNATURE_KEY=<signature secret key sandbox>
MIDTRANS_CLIENT_KEY=<client key sandbox>
MIDTRANS_IS_PRODUCTION=false
```

`MIDTRANS_IS_PRODUCTION=false` wajib untuk sandbox; aplikasi mengarah
ke `app.sandbox.midtrans.com` selama nilai ini `false`.

Siapkan database dan plan:

```bash
php artisan migrate --seed
npm install
npm run build
```

Hasil yang diharapkan: plan Free, Pro (Rp49.000/bulan), dan Business
(Rp149.000/bulan) ter-seed. Harga ini usulan awal dan bisa diubah
platform admin.

## 3. Jalankan server dan tunnel publik

Webhook Midtrans harus mencapai URL HTTPS publik; Midtrans tidak bisa
mengirim notifikasi ke `localhost`. Gunakan tunnel, misalnya ngrok:

```bash
php artisan serve --port=8000
ngrok http 8000
```

Catat URL HTTPS dari tunnel, misalnya
`https://contoh-acak.ngrok-free.app`, lalu set `APP_URL` di `.env` ke
URL itu dan bersihkan cache konfigurasi:

```dotenv
APP_URL=https://contoh-acak.ngrok-free.app
```

```bash
php artisan config:clear
```

Hasil yang diharapkan: membuka URL tunnel di peramban menampilkan
StockPilot, sama seperti `http://127.0.0.1:8000`.

## 4. Daftarkan URL notifikasi di dashboard sandbox

1. Di MAP dengan environment **Sandbox**, buka
   **Settings > Configuration**.
2. Isi **Payment Notification URL** dengan URL tunnel ditambah jalur
   webhook aplikasi:

   ```text
   https://contoh-acak.ngrok-free.app/webhooks/midtrans
   ```

3. Klik **Update**.

URL finish redirect tidak wajib diatur di dashboard karena aplikasi
mengirim callback finish (halaman billing workspace) pada tiap
permintaan Snap. Recurring dan Pay Account Notification URL biarkan
kosong; StockPilot tidak memakai keduanya.

Hasil yang diharapkan: dashboard menyimpan URL notifikasi sandbox.
Pengaturan ini terpisah dari Production dan tidak mengubahnya.

## 5. Skenario uji berurutan

Gunakan workspace uji dan akun owner workspace itu. Billing hanya bisa
diakses owner; member akan ditolak.

1. **Buka billing.** Masuk sebagai owner, buka halaman Billing
   workspace. Hasil: plan Free, Pro, dan Business tampil dengan harga
   dan batasnya.
2. **Checkout Pro bulanan.** Pilih plan **Pro**, siklus **Monthly**,
   klik **Choose plan**. Hasil: peramban diarahkan ke halaman Snap
   sandbox Midtrans dengan nominal **Rp49.000**. Di database/halaman
   billing, pembayaran berstatus pending dan subscription Pro masih
   pending — belum aktif sebelum pembayaran terkonfirmasi.
3. **Bayar dengan kartu test resmi sandbox.** Di halaman Snap pilih
   kartu kredit/debit dan isi kredensial test dari dokumentasi resmi
   Midtrans:
   - Nomor kartu: `4811 1111 1111 1114` (Visa, transaksi diterima)
   - CVV: `123`
   - Bulan/tahun kedaluwarsa: bulan apa pun dan tahun masa depan,
     misalnya `01` / `30`
   - OTP/3DS bila diminta: `112233`

   Hasil: Snap menyatakan pembayaran berhasil dan mengarahkan kembali
   ke halaman billing workspace. Redirect ini sendiri bukan bukti
   pembayaran; bukti adalah webhook langkah berikutnya.
4. **Webhook settlement.** Tunggu beberapa saat, lalu muat ulang
   halaman billing. Hasil: pembayaran berstatus **Paid**, subscription
   Pro aktif dengan tanggal akhir sekitar satu bulan, dan batas
   workspace naik menjadi 10 pengguna, 500 produk, 5 gudang. Di
   dashboard sandbox, transaksi yang sama berstatus settlement.
5. **Notifikasi berulang tidak menggandakan.** Bila dashboard sandbox
   menyediakan kirim ulang notifikasi pada riwayat notifikasi
   transaksi itu, kirim ulang notifikasi settlement yang sama. Hasil:
   tanggal akhir subscription tidak bergeser dan tidak ada periode
   tambahan. Bila menu kirim ulang tidak tersedia, catat langkah ini
   sebagai belum terverifikasi manual; perilaku idempotennya sudah
   terkunci test otomatis.
6. **Kegagalan tetap aman (opsional).** Ulangi checkout plan lain dan
   bayar dengan kartu test yang ditolak bank menurut dokumentasi resmi
   (`4911 1111 1111 1113`). Hasil: tidak ada subscription berbayar
   aktif palsu; pembayaran berakhir gagal/dibatalkan sesuai notifikasi.

Catat untuk laporan: order ID, status transaksi di dashboard sandbox,
status pembayaran dan subscription di StockPilot, serta batas sesudah
aktif. Jangan catat kunci apa pun.

## 6. Bersihkan sesudah selesai

1. Hentikan tunnel dan server lokal.
2. Hapus nilai `MIDTRANS_SERVER_KEY`, `MIDTRANS_SIGNATURE_KEY`, dan
   `MIDTRANS_CLIENT_KEY` dari `.env`, atau kembalikan `.env` ke
   keadaan tanpa kunci. Pastikan `.env` tidak pernah ter-commit.
3. Bila kunci sandbox sempat terlihat pihak lain atau tertempel di
   tempat yang salah, regenerasi/rotasi kunci itu di
   **Settings > Access Keys** dashboard sandbox, lalu pakai nilai baru
   pada pengujian berikutnya.
4. URL notifikasi sandbox boleh dibiarkan menunjuk tunnel lama yang
   sudah mati, tetapi lebih rapi dikosongkan atau diganti pada
   pengujian berikutnya karena URL tunnel biasanya berubah.

## Batas bukti

Runbook ini membuktikan sandbox saja. Ia tidak membuktikan kredensial
Production, uang sungguhan, SMTP, atau kesiapan produksi. Aktivasi
Production mengikuti `docs/billing-midtrans.md` dan
`docs/production-deployment.md`.
