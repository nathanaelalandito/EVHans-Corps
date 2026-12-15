# Module Development Log Template - EVChargeHub

Gunakan dokumen ini untuk mencatat pembuatan, perubahan, perbaikan, penghapusan, dan keputusan teknis pada setiap modul EVChargeHub. Template ini membantu tim melacak perkembangan modul dari sisi frontend, backend, database, API, dokumentasi, dan testing.

## 1. Informasi Modul

| Item | Isi |
| --- | --- |
| Nama Modul | `[Driver / Vehicle / Wallet / Payment / Station / Charger / Operator / Admin / Report / Audit]` |
| Kode Modul | `[MOD-XX]` |
| PIC | `[Nama anggota tim]` |
| Reviewer | `[Nama reviewer]` |
| Status Modul | `[Planned / In Progress / Review / Done / Blocked]` |
| Prioritas | `[MUST / SHOULD / COULD / WONT]` |
| Versi Dokumen | `[v1.0]` |
| Tanggal Dibuat | `[DD MMM YYYY]` |
| Tanggal Update Terakhir | `[DD MMM YYYY]` |

## 2. Ringkasan Modul

`[Jelaskan fungsi modul secara singkat. Sebutkan aktor yang menggunakan modul, masalah yang diselesaikan, dan output utama modul.]`

Contoh:

`Modul Wallet digunakan oleh pengemudi EV untuk melihat saldo, melakukan top up, dan melakukan hold saldo sebelum sesi charging dimulai. Modul ini terhubung dengan Payment Gateway dan Charging Session.`

## 3. Scope Modul

### Termasuk

- `[Fitur yang termasuk dalam modul]`
- `[Proses bisnis yang ditangani]`
- `[Data yang dikelola]`

### Tidak Termasuk

- `[Fitur yang tidak termasuk]`
- `[Proses yang ditangani modul lain]`

## 4. Aktor Terkait

| Aktor | Kebutuhan dalam Modul |
| --- | --- |
| Pengemudi EV | `[Kebutuhan]` |
| Operator Charging Station | `[Kebutuhan]` |
| Admin Sistem | `[Kebutuhan]` |
| Payment Gateway | `[Kebutuhan]` |
| Sistem EVChargeHub (simulasi) | `[Kebutuhan]` |

## 5. Requirement Terkait

| Kode Requirement | Judul | Prioritas | Catatan |
| --- | --- | --- | --- |
| `[FRxx/NFRxx]` | `[Judul requirement]` | `[MUST/SHOULD/COULD/WONT]` | `[Catatan]` |

## 6. Log Perubahan Modul

| Tanggal | Tipe | Deskripsi Perubahan | Alasan | Dampak | PIC | Status |
| --- | --- | --- | --- | --- | --- | --- |
| `[DD MMM YYYY]` | `[Create / Update / Fix / Remove / Refactor / Decision]` | `[Apa yang dibuat atau diubah]` | `[Mengapa perubahan dilakukan]` | `[Dampak ke UI/API/DB/flow/dokumen]` | `[Nama]` | `[Done/In Review/Pending]` |

Contoh catatan untuk modul Pembayaran: `11 Nov 2026 | Update | Nota untuk transaksi charging dan Top Up dapat dicetak atau dibagikan sebagai PDF | Driver memerlukan bukti transaksi yang mudah disimpan dan dibagikan | Riwayat transaksi, detail pembayaran API, dan tampilan cetak; tanpa perubahan skema | Tim EVChargeHub | Done`.

Contoh catatan untuk Konfigurasi Sistem: `11 Nov 2026 | Fix | Driver membaca status Arrival Check dan radius dari konfigurasi backend | Tombol Mulai Charging sebelumnya memakai radius hard-coded sehingga tetap meminta Driver berada dekat station walau mode uji jarak jauh aktif | Tambah endpoint konfigurasi kedatangan untuk Driver dan samakan perilaku tombol dengan validasi server | Tim EVChargeHub | Done`.

Contoh catatan untuk direktori Operator: `11 Nov 2026 | Fix | Tampilkan notifikasi pembuatan Operator di dekat form dan perbarui daftar tanpa menutup halaman | Admin perlu konfirmasi langsung setelah akun berhasil dibuat | Tambah status sukses/gagal yang dapat diakses pembaca layar dan indikator proses submit | Tim EVChargeHub | Done`.

Contoh catatan untuk edit profil Operator: `15 Des 2026 | Update | Admin dapat mengubah nama, email @ops.ac.id, nomor telepon, dan alamat Operator dari tabel Kelola Operator | Data akun yang keliru perlu diperbaiki tanpa mencampur pengelolaan status dan penugasan station | Perluas form dan payload profil, validasi email unik/domain serta telepon, tampilkan alamat pada respons dashboard Admin, dan simpan perubahan profil bersama audit dalam satu transaksi; tanggal lahir tetap tidak dapat diedit selama nilai pembuatan masih berupa placeholder | Tim EVChargeHub | Done`.

Contoh catatan untuk tata letak Edit Profil Operator: `15 Des 2026 | Update | Form Edit Profil Operator disusun dua kolom seimbang pada desktop, satu kolom pada layar kecil, dan tombol aksi dirapatkan | Susunan sebelumnya menyisakan ruang kosong, tidak seimbang, serta memecah label Alamat (opsional) ke baris terpisah | Perbarui grid responsive, label alamat, dan tinggi awal textarea pada operatorAdminDashboard.css serta markup OperatorAdminDashboard.jsx; tanpa perubahan API atau database | Tim EVChargeHub | Done`.

Contoh catatan untuk jalan pintas penugasan Operator: `15 Des 2026 | Update | Aksi Atur station pada Daftar Operator membuka dialog pencarian dan pemilihan station, menandai status penugasan, lalu menuju ke tab Petugas pada detail station terpilih | Admin perlu memilih station tujuan karena satu Operator dapat bertugas di beberapa station; navigasi langsung sebelumnya selalu memilih station pertama | Perbarui dialog responsif pada OperatorAdminDashboard.jsx dan gaya sesuai Design DNA; pemilihan tidak menyimpan perubahan penugasan, yang tetap dilakukan eksplisit di tab Petugas; tanpa perubahan API atau database | Tim EVChargeHub | Done`.

Contoh catatan untuk modul Driver (validasi nomor telepon): `14 Nov 2026 | Fix | Nomor telepon dibatasi hanya angka dengan panjang maksimal 15 digit pada form Registrasi, Edit Profil Driver, Pengaturan Operator, dan form Operator Admin; aturan yang sama diterapkan di API dan kolom user_profile.nomor_telepon diperluas dari CHAR(13) menjadi VARCHAR(15) | Batas sebelumnya tidak konsisten (registrasi 15, profil dan Operator 13, kolom DB 13) sehingga nomor 14–15 digit dapat ditolak atau gagal tersimpan | Tambah util frontend utils/phone.js, validasi regex ^[0-9]{1,15}$ pada AuthController, UpdateProfileDriverRequest, OperatorController, dan OperationsController, serta migration 2026_11_14_000001_extend_nomor_telepon_on_user_profile_table; rollback migration gagal bila sudah ada nomor lebih dari 13 digit | Tim EVChargeHub | Done`.

Contoh catatan untuk modul Charging (station tutup): `18 Nov 2026 | Fix | Mulai Charging dinonaktifkan untuk station yang sedang tutup; kartu rute menampilkan pesan Station sedang tutup dan jam buka berikutnya, sementara Tampilkan Rute, Google Maps, dan Detail tetap tersedia | Driver sebelumnya masih dapat membuka alur charging ke station tutup dan baru ditolak server di tengah langkah | Tambah helper isStationClosed pada DriverDashboard.jsx (is_open false atau status Tutup Sementara) yang dipakai pada tombol kartu rute, pilihan port, openStartCharging, dan alur lanjut setelah Top Up, serta kelas route-card-closed pada startCharging.css; tanpa perubahan API atau skema karena validasi server sudah ada | Tim EVChargeHub | Done`.

Contoh catatan untuk modul Wallet (PIN Keamanan): `14 Nov 2026 | Create | Menu PIN Keamanan ditambahkan pada panel Pengaturan Driver untuk membuat PIN, mengubah PIN, dan mengatur ulang PIN dengan password akun, termasuk status PIN dan status dompet terkunci | PIN wajib dimiliki sebelum memulai charging, tetapi sebelumnya tidak ada antarmuka pengaturannya di menu Pengaturan | Tambah komponen PinSecuritySettings.jsx dan item menu dengan badge Belum dibuat; memakai endpoint /api/wallet/pin yang sudah ada tanpa perubahan API atau skema; fitur nonaktifkan PIN sengaja tidak ditampilkan | Tim EVChargeHub | Done`.

Contoh catatan untuk modul Charging (notifikasi sesi Driver): `18 Nov 2026 | Fix | Kotak pemberitahuan sesi (mis. Laporan gangguan terkirim) dibuat selebar kartu Invoice dan diberi tombol silang untuk menutupnya | Kotak sebelumnya lebih sempit dari kartu di bawahnya dan tidak dapat ditutup | Tambah tombol tutup (aria-label Tutup pemberitahuan) yang mengosongkan sessionNotice dan gaya home-session-notice pada driverDashboard.css; tanpa perubahan API atau skema | Tim EVChargeHub | Done`.

## 7. File Terkait

| Area | File/Path | Perubahan | Catatan |
| --- | --- | --- | --- |
| Frontend | `[frontend/src/...]` | `[Create/Update/Delete]` | `[Catatan]` |
| Backend | `[backend/app/...]` | `[Create/Update/Delete]` | `[Catatan]` |
| Routes/API | `[backend/routes/api.php]` | `[Create/Update/Delete]` | `[Catatan]` |
| Database | `[migration/model/seeder]` | `[Create/Update/Delete]` | `[Catatan]` |
| Dokumentasi | `[docs/...]` | `[Create/Update/Delete]` | `[Catatan]` |

## 8. API Terkait

| Method | Endpoint | Fungsi | Status | Catatan |
| --- | --- | --- | --- | --- |
| `GET` | `/api/...` | `[Fungsi endpoint]` | `[New/Changed/Deprecated/Removed]` | `[Catatan]` |
| `POST` | `/api/...` | `[Fungsi endpoint]` | `[New/Changed/Deprecated/Removed]` | `[Catatan]` |
| `PUT/PATCH` | `/api/...` | `[Fungsi endpoint]` | `[New/Changed/Deprecated/Removed]` | `[Catatan]` |
| `DELETE` | `/api/...` | `[Fungsi endpoint]` | `[New/Changed/Deprecated/Removed]` | `[Catatan]` |

## 9. Database Terkait

| Tabel/Entitas | Perubahan | Field/Relasi | Catatan |
| --- | --- | --- | --- |
| `[nama_tabel]` | `[Create table / Add field / Update field / Add relation / Remove field]` | `[field atau relasi]` | `[Catatan]` |

## 10. Alur Modul

1. `[Langkah 1]`
2. `[Langkah 2]`
3. `[Langkah 3]`
4. `[Langkah 4]`

## 11. Aturan Bisnis Modul

- `[Aturan bisnis 1]`
- `[Aturan bisnis 2]`
- `[Aturan bisnis 3]`

Contoh aturan untuk EVChargeHub:

- Charging tidak dapat dimulai jika saldo Dompet Digital kurang dari estimasi biaya.
- Charger harus divalidasi ulang sebelum sesi charging dimulai.
- Biaya akhir dihitung berdasarkan daya aktual dan biaya parkir flat.
- Operator hanya dapat mengakses station sesuai penugasan admin.
- Satu Operator dapat ditugaskan ke beberapa station.
- Satu station dapat ditangani beberapa Operator; station tanpa Operator harus Nonaktif sampai ditugaskan.
- Admin dan Operator yang ditugaskan boleh mengubah tarif secara langsung atau menjadwalkan perubahan.
- Sesi aktif mempertahankan tarif pada saat sesi dimulai; jadwal tarif yang belum berlaku dapat diubah atau dibatalkan.
- Operator mengatur status operasional secara manual; status charging mengikuti sesi aktif melalui sistem.
- Operator dapat menghentikan sesi dengan alasan wajib; sistem menghitung biaya aktual, menyelesaikan pembayaran, dan mengembalikan sisa saldo hold.
- Perubahan status charger/port menjadi Gangguan atau Perawatan menghentikan sesi aktif dan menyelesaikan transaksi sebelum status perangkat diperbarui.
- Admin dan Operator dapat mengubah data teknis charger/port; Operator hanya pada station tugas dan wajib mengisi alasan.
- Admin dan Operator yang ditugaskan sama-sama dapat membuat charger/port, mengedit data teknis, dan mengubah status. Perubahan dicatat dengan alasan; Admin memiliki cakupan semua station.
- Status Sedang Mengisi ditentukan sistem. Perubahan status perangkat yang masih memiliki sesi aktif menyelesaikan sesi dan merekonsiliasi hold terlebih dahulu.
- Perubahan status station tidak menghentikan sesi aktif, tetapi station Nonaktif/Maintenance menolak sesi baru.
- Tindakan penghentian sesi, perubahan data teknis, dan perubahan status mencatat aktor, station, waktu, alasan, dan nilai sebelum/sesudah.
- Admin dapat mengubah konfigurasi operasional serta simulasi; laporan Admin mendukung filter periode, station, dan charger.
- Laporan gangguan memiliki status penanganan Menunggu, Sedang Ditangani, dan Selesai. Laporan baru berstatus Menunggu.
- Operator menindaklanjuti laporan gangguan dari modal Detail Laporan Gangguan: Mulai penanganan hanya tersedia saat Menunggu, Tandai selesai tersedia sampai laporan Selesai.
- Setiap perubahan status laporan gangguan wajib disertai alasan 5–500 karakter. Tombol aksi tidak aktif selama alasan belum valid atau penyimpanan berlangsung, dan kegagalan simpan menampilkan pesan tanpa mengubah status.
- Laporan berstatus Selesai tidak menampilkan panel tindak lanjut lagi.
- Halaman awal Admin menampilkan ringkasan lintas station dan daftar perhatian dengan akses cepat ke modul terkait.
- Perubahan penugasan Operator menggunakan pilihan yang dapat ditinjau sebelum disimpan; perubahan status meminta alasan melalui konfirmasi.
- Penugasan dikelola dari detail station dalam satu perubahan batch dengan pencarian Operator aktif, pratinjau jumlah penambahan/pelepasan, dan umpan balik setelah simpan. Direktori Operator menjadi tampilan informasi/jalan pintas ke station.
- Direktori Operator dapat dicari berdasarkan nama, email, nomor telepon, atau station tugas dan difilter menurut status akun serta station; kartu memakai tata letak responsif dua/tiga/satu kolom.
- Penggantian daftar petugas hanya memengaruhi station yang sedang dibuka. Station aktif tidak dapat disimpan tanpa Operator aktif; Admin dapat menonaktifkan station melalui konfirmasi status sebelum mengosongkan penugasan.
- Perubahan penting mencatat aktor, waktu, dan nilai sebelum/sesudah.

Aturan UX dan fungsi Driver:

- GPS pengguna adalah sumber perhitungan jarak. Jika lokasi belum valid, daftar station tetap dapat dibuka tetapi tidak menampilkan jarak/urutan terdekat seolah-olah lokasi nyata; sediakan status dan tindakan coba lagi.
- Dashboard Station Sekitar menampilkan maksimal tiga rekomendasi kompatibel dengan kendaraan aktif dan mengurutkannya berdasarkan GPS bila valid. Filter Maps tidak mengubah rekomendasi dashboard; Maps selalu menampilkan peta dan daftar hasil secara bersamaan. Rating hanya boleh diaktifkan jika data ulasan nyata tersedia.
- Status sesi aktif disinkronkan berkala dengan server. Jika server menyatakan sesi berakhir, UI segera menghapus panel sesi aktif dan memperbarui saldo, station, serta riwayat. Kegagalan sinkronisasi harus terlihat.
- Rincian estimasi biaya memisahkan energi, parkir, total, dan dana hold; UI menjelaskan bahwa biaya aktual direkonsiliasi setelah sesi berakhir.
- Di Maps, tombol Kembali dan judul menjadi kontrol terpisah pada bagian atas Card Pencarian. Pencarian, dropdown konektor, filter lanjutan, jumlah hasil, dan hasil station tinggal dalam panel yang sama dan dapat diperluas. Tombol Filter menunjukkan jumlah filter aktif dan menyediakan Hapus pencarian dan filter.
- Maps tidak memiliki toggle Peta/Daftar. Desktop memakai Card Pencarian mengambang selebar sekitar 380px dengan radius pada semua sudut; mobile menampilkan peta di atas dan daftar yang discroll di panel bawah.
- Memilih kartu station menyorot marker terkait; memilih marker memilih kartu station yang sama. Dropdown konektor menyediakan Semua sebagai nilai awal.
- Beranda memprioritaskan sapaan/kendaraan, saldo dan saldo tertahan, satu CTA pencarian, sesi aktif jika ada, dan tiga rekomendasi station. Station Sekitar mengisi sekitar 30% lebar konten desktop; Riwayat Transaksi mengisi sekitar 70%.
- Judul Riwayat Transaksi, Periode, dan Cari Transaksi ditata sebaris pada desktop, tepat di atas dua tabel berdampingan. Masing-masing tabel menampilkan maksimal lima transaksi; hasil satu halaman dibagi seimbang, dengan navigasi Sebelumnya/Berikutnya dan tanggal Custom yang muncul saat dipilih.
- Riwayat membedakan arus dana secara konsisten: Top Up memakai panah naik hijau dan nominal positif; pembayaran memakai panah turun merah dan nominal negatif. Status pembayaran ditampilkan terpisah dari arah dana.
- Header Driver menata card sapaan/kendaraan aktif, saldo, dan Cari Charging Station dalam satu baris pada desktop lebar. Pada tablet, pencarian turun ke baris berikutnya; pada layar ponsel card ditumpuk. Tombol Tambah Kendaraan berada di samping label Kendaraan Aktif; Notifikasi dan Pengaturan berada di sisi sapaan.
- Sesi aktif ditampilkan sekali pada beranda, tanpa notifikasi duplikat.
- Pemberitahuan hasil tindakan sesi (mis. Laporan gangguan terkirim, sesi berakhir, atau sesi dilanjutkan otomatis) tampil sebagai kotak status selebar kartu Invoice di beranda, dengan tombol silang (✕) untuk menutupnya. Kotak memakai warna sukses dan tidak muncul bila sesi aktif masih ditampilkan.
- Station yang sedang tutup (di luar jam operasional WIB atau berstatus Tutup Sementara) tidak dapat dipakai memulai charging: tombol Mulai Charging dan pilihan port dinonaktifkan, dan kartu rute menampilkan pesan Station sedang tutup beserta jam buka berikutnya. Driver tetap dapat Tampilkan Rute, membuka Google Maps, dan melihat Detail. Server tetap menolak permintaan mulai charging ke station tutup.
- Layout desktop memakai dua kolom konten yang proporsional; layar kecil menjadi satu kolom dengan urutan informasi yang sama.
- Saat GPS tidak tersedia, satu pesan lokasi ditampilkan dan jarak di kartu disembunyikan agar tidak berulang.
- Ikon memakai sistem ikon aplikasi; emoji tidak digunakan sebagai ikon kontrol atau status.
- Menu Pengaturan Driver memuat PIN Keamanan. Layar ini menampilkan status PIN (aktif/belum dibuat) dan status dompet terkunci beserta batas waktunya, serta menyediakan Buat PIN, Ubah PIN, dan Lupa PIN (atur ulang dengan password akun). Badge Belum dibuat tampil di menu selama PIN belum ada.
- PIN terdiri dari 6 digit angka dan tidak ditampilkan sebagai teks biasa. Konfirmasi PIN baru wajib sama, PIN baru tidak boleh sama dengan PIN lama, dan dompet terkunci 15 menit setelah 3 kali PIN salah. Menonaktifkan PIN tidak disediakan di antarmuka karena PIN diwajibkan untuk memulai charging.

Aturan UX dashboard Operator:

- Nama station aktif selalu terlihat; pemilih hanya diperlukan jika Operator memiliki beberapa station tugas.
- Dashboard mengutamakan station aktif dan ringkasan kondisi port. Gangguan dibuka dan ditangani di Kelola Charger.
- Penghentian sesi memerlukan konfirmasi dan alasan; navigasi utama tetap tersedia di layar kecil.
- Sidebar Dashboard Operator, Kelola Charger, dan Laporan menggunakan pola visual card Admin, tanpa menyamakan tautan atau hak akses kedua peran.
- Sidebar menampilkan label pada desktop/tablet dan menjadi navigasi bawah pada layar kecil.
- Metrik memakai placeholder saat pemuatan awal; station kosong dibedakan dari kegagalan jaringan. Badge notifikasi hanya menghitung alert dari endpoint.
- Sesi aktif berubah menjadi kartu responsif pada layar kecil agar informasi dan tombol Akhiri Sesi mudah digunakan.

Aturan UX Laporan Gangguan:

- Modal Detail Laporan Gangguan menampilkan nomor laporan `LPG-######`, status, jenis gangguan, rincian charger/station/sesi/pelapor/waktu, dan deskripsi. Pelapor kosong ditampilkan sebagai Sistem / Sensor.
- Panel Tindak lanjut Operator berada di dalam isi modal, memakai kartu bergaya sama dengan bagian lain, dan hanya tampil bila status belum Selesai.
- Kolom Alasan perubahan status memiliki label terlihat, placeholder contoh, penghitung karakter (maks. 500), dan petunjuk minimal 5 karakter yang berubah menjadi peringatan bila belum terpenuhi.
- Mulai penanganan memakai varian peringatan lembut yang senada dengan badge Sedang Ditangani; Tandai selesai memakai varian primer hijau. Keduanya memakai ikon dan label teks, serta menempati lebar penuh di layar kecil.
- Saat menyimpan, label Tandai selesai berubah menjadi Menyimpan…; kesalahan tampil sebagai pesan status di modal.
- Cetak / Simpan PDF tidak menyertakan panel tindak lanjut; Bagikan PDF mengunduh file sebagai fallback bila berbagi file tidak didukung.

Aturan UX modul Station & Charger:

- Daftar station mendukung pencarian nama/alamat dan filter status operasional sesuai cakupan hak akses.
- Jumlah unit berstatus operasional dan jumlah port tersedia ditampilkan sebagai metrik terpisah.
- Detail station disusun dalam bagian Ringkasan, Charger & Port, dan Tarif.
- Ringkasan Admin menunjukkan apakah station sudah memiliki Operator yang ditugaskan; station tanpa Operator tetap Nonaktif.
- Pengguna melihat tarif berjalan, tarif baru, waktu efektif, dan dampak perubahan terhadap sesi aktif sebelum menyimpan.
- Perubahan status meminta alasan dan menjelaskan konsekuensi terhadap sesi aktif.

Aturan alur penambahan station:

- Form penambahan berada pada halaman wizard Informasi, Operator, Tarif awal, dan Tinjau & simpan.
- Station selalu dibuat Nonaktif; tanpa Operator station hanya dapat disimpan sebagai draft Nonaktif.
- Aktivasi wajib memiliki sekurangnya satu Operator aktif dan alasan aktivasi. Tarif dapat diatur di wizard atau setelah station dibuat; isian tarif yang dimulai harus lengkap.
- Form Tambah Operator di dalam wizard membuat akun sekaligus penugasan ke station baru.
- Penugasan Operator lama dipertahankan saat ditambahkan pada station baru.
- Jika tahapan lanjutan gagal, station yang sudah tercipta tetap Nonaktif dan dapat dilanjutkan tanpa duplikasi.
- Kode `SPKLU-####` unik disimpan sebagai kode panggil terpisah dari ID database; awalan `EVCharge Hub` tidak disimpan pada nama station.
- Pemilih titik lokasi menyediakan pencarian alamat eksplisit, pilihan hasil, peta lebih besar, dan pemilihan manual.
- Form email Operator hanya menerima nama email, mencegah autofill email akun Admin, menambahkan `@ops.ac.id`, dan memvalidasi keunikan email lengkap.
- Nomor telepon (Driver, Operator, dan Admin saat membuat Operator) hanya menerima angka dengan panjang 1–15 digit; pembatasan diterapkan pada form, API, dan kolom database `VARCHAR(15)`. Karakter non-angka dibuang otomatis saat mengetik atau menempel.
- Biaya minimum bersifat opsional dengan default Rp0; bila diberi nilai positif, ia menjadi batas minimum biaya energi.

## 12. Dampak Perubahan

| Area Terdampak | Dampak | Tindakan Lanjutan |
| --- | --- | --- |
| UI | `[Dampak]` | `[Tindakan]` |
| API | `[Dampak]` | `[Tindakan]` |
| Database | `[Dampak]` | `[Tindakan]` |
| Authorization | `[Dampak]` | `[Tindakan]` |
| Testing | `[Dampak]` | `[Tindakan]` |
| Dokumentasi | `[Dampak]` | `[Tindakan]` |

## 13. Risiko dan Kendala

| Risiko/Kendala | Dampak | Solusi/Mitigasi | Status |
| --- | --- | --- | --- |
| `[Risiko atau kendala]` | `[Dampak]` | `[Solusi]` | `[Open/Resolved]` |

## 14. Keputusan Teknis

| Tanggal | Keputusan | Alasan | Diputuskan Oleh |
| --- | --- | --- | --- |
| `[DD MMM YYYY]` | `[Keputusan teknis]` | `[Alasan]` | `[Nama]` |

## 15. Checklist Implementasi

- `[ ]` Requirement modul sudah jelas.
- `[ ]` UI sudah dibuat atau diperbarui.
- `[ ]` API sudah dibuat atau diperbarui.
- `[ ]` Database/migration/model sudah dibuat atau diperbarui.
- `[ ]` Validasi input sudah dibuat.
- `[ ]` Authentication dan authorization sudah sesuai.
- `[ ]` Loading, empty, error, dan success state sudah dibuat.
- `[ ]` Audit log dibuat jika modul mengubah data penting.
- `[ ]` Manual test sudah dilakukan.
- `[ ]` Test case sudah dicatat.
- `[ ]` Dokumentasi modul sudah diperbarui.
- `[ ]` Perubahan sudah direview.

## 16. Catatan Testing

| ID Test | Skenario | Data Uji | Hasil Diharapkan | Status | Catatan |
| --- | --- | --- | --- | --- | --- |
| `[TC-XX]` | `[Skenario]` | `[Data uji]` | `[Hasil yang diharapkan]` | `[Pass/Fail/Blocked]` | `[Catatan]` |

## 17. Riwayat Versi Dokumen

| Versi | Tanggal | Perubahan | Penulis |
| --- | --- | --- | --- |
| `v1.0` | `[DD MMM YYYY]` | `Dokumen awal dibuat.` | `[Nama]` |
