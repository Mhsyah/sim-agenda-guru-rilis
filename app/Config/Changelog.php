<?php

namespace Config;

/**
 * Catatan rilis bawaan aplikasi (offline). Versi terbaru di urutan pertama.
 * Saat merilis versi baru: tambahkan entri di atas dan ubah app_version().
 */
class Changelog
{
    /** @var list<array{version: string, date: string, notes: list<string>}> */
    public static array $releases = [
        [
            'version' => '0.12.0',
            'date'    => '2026-12-13',
            'notes'   => [
                'Bobot Nilai per jenjang: tiap mapel dapat memakai bobot dan KKTP berbeda untuk jenjang VII, VIII, dan IX. Urutannya: khusus kelas, jenjang, lalu semua kelas.',
                'Halaman Bobot Nilai menampilkan satu tabel per mapel dengan kolom per jenjang, termasuk keterangan bila masih mengikuti semua kelas.',
            ],
        ],
        [
            'version' => '0.11.0',
            'date'    => '2026-12-13',
            'notes'   => [
                'Bobot Nilai menjadi satu tabel: Rata-rata Formatif, ASTS, ASAS (total wajib 100%), dan KKTP. Diatur tiap guru per mapel, untuk semua kelas atau khusus satu kelas, dan dipakai di semua rekap serta ekspor.',
                'Bobot lama diubah otomatis: Tugas Harian + UH menjadi Formatif, ATS menjadi ASTS, AAS menjadi ASAS.',
                'Nilai remedial untuk UH, ASTS, dan ASAS pada Input Nilai dan impor. Nilai murni tetap tersimpan; siswa di bawah KKTP memakai nilai remedial paling tinggi sebesar KKTP.',
                'Rekap Nilai dirapikan: kolom dikelompokkan menjadi Formatif, Sumatif, dan Hasil akhir; kolom Murni, Remedial, Dipakai muncul bila ada remedial; nilai akhir yang belum lengkap diberi keterangan sementara.',
            ],
        ],
        [
            'version' => '0.10.1',
            'date'    => '2026-12-10',
            'notes'   => [
                'Rekap Nilai: tab "Nilai akhir" dihapus; halaman langsung membuka "Rekap & Grafik". Ekspor CSV nilai akhir tetap tersedia.',
            ],
        ],
        [
            'version' => '0.10.0',
            'date'    => '2026-12-10',
            'notes'   => [
                'Rekap Nilai berformat Daftar Nilai sekolah: tab "Rekap & Grafik" (rekap per kelas satu jenjang, ketuntasan & rata-rata per TP, 4 grafik), "Nilai per jenjang" (gabungan semua kelas dengan peringkat paralel), dan "Per kelas" (Nilai TP, Rata-rata Formatif, ASTS, ASAS, Nilai Akhir, Predikat, Peringkat, Status).',
                'Pengaturan bobot Formatif/ASTS/ASAS (bawaan 50/25/25) dan KKTP batas tuntas (bawaan 78) per mapel; nilai di bawah KKTP ditandai merah.',
                'Ekspor Excel multi-sheet seperti file sekolah: Rekap & Grafik, Nilai <mapel>, dan satu lembar per kelas; siap cetak dengan kop & tanda tangan.',
            ],
        ],
        [
            'version' => '0.9.1',
            'date'    => '2026-12-09',
            'notes'   => [
                'Perbaikan: tabel rencana tindak lanjut (student_followups) yang tidak terbuat di sebagian hosting kini dibuat ulang otomatis tanpa foreign key, sehingga galat "Table student_followups doesn\'t exist" hilang; halaman Siswa Perlu Perhatian tetap tampil meski tabel belum ada.',
            ],
        ],
        [
            'version' => '0.9.0',
            'date'    => '2026-12-08',
            'notes'   => [
                'Dashboard admin: siswa per jenjang (L/P), siswa per kelas, PDBK per jenjang, rekap ketercapaian per jenjang dalam 4 tingkat KKTP (Kurikulum Merdeka), dan ringkasan siswa perlu perhatian.',
                'Siswa Perlu Perhatian (admin & guru): siswa belum tercapai, alpa 3 kali atau lebih, dan PDBK, lengkap dengan rencana tindak lanjut (remedial, pengayaan, pendampingan, konseling, komunikasi orang tua); siap cetak & ekspor Excel.',
                'Rekap Nilai → Deskripsi rapor: deskripsi capaian tertinggi & perlu peningkatan per siswa disusun otomatis dari tingkat KKTP tiap TP; tombol salin dan ekspor Excel untuk e-Rapor.',
                'Jenis asesmen baru: Asesmen Diagnostik (awal) untuk mengenali kesiapan murid; tidak dihitung ke nilai akhir maupun ketercapaian.',
                'Ekspor Excel rekap ketercapaian di Laporan Grafik & Statistik; admin kini dapat membuka Grafik & Statistik dan Siswa Perlu Perhatian.',
                'Pemilihan TP asesmen lebih sederhana: satu baris per TP dan hanya TP terpilih yang tampil; TP lain dibuka lewat tombol "Pilih TP lain".',
                'Data Siswa (admin): aksi massal khusus "Ubah jenis PDBK" untuk mengganti jenis PDBK banyak siswa sekaligus tanpa mengubah status.',
            ],
        ],
        [
            'version' => '0.8.2',
            'date'    => '2026-12-08',
            'notes'   => [
                'Asesmen: TP yang diukur dicentang otomatis dari agenda mengajar kelas & mapel itu (UH sejak UH sebelumnya, ATS/AAS sejak awal semester, Tugas Harian dari agenda terakhir); tetap bisa memilih lebih dari satu dan mengubah centangan.',
                'Data Siswa (admin): aksi massal "Ubah status / PDBK" untuk mengubah status, penanda PDBK, dan jenis PDBK beberapa siswa sekaligus.',
            ],
        ],
        [
            'version' => '0.8.1',
            'date'    => '2026-12-08',
            'notes'   => [
                'Perbaikan: CP, TP, ATP, dan KKTP hanya tampil untuk guru yang mengajar mapelnya; mapel guru kini juga dikenali dari jadwal & pembagian kelas (bukan hanya profil), sehingga guru tanpa pembagian mapel tidak lagi melihat semua mapel.',
                'CP, TP, ATP, KKTP, dan dokumen kurikulum dibagi per mapel: guru yang mengajar mapel yang sama melihat data yang sama.',
            ],
        ],
        [
            'version' => '0.8.0',
            'date'    => '2026-12-07',
            'notes'   => [
                'Menu Laporan → Grafik & Statistik: ketercapaian siswa & nilai rata-rata per kelas, ketercapaian per capaian pembelajaran beserta daftar siswa yang belum tercapai, jumlah siswa & jenis kelamin per kelas, dan PDBK per jenjang; siap cetak.',
                'Rekap Nilai: tab Grafik ketercapaian per bulan & per semester; cetak rekap memuat keterangan pengaturan & formula di bawah tabel serta tanda tangan guru mapel & kepala sekolah.',
                'Cetak Nilai per Asesmen dan Daftar Siswa dirapikan (judul, identitas, keterangan, tanda tangan); Daftar Siswa menampilkan penanda PDBK yang tidak ikut tercetak.',
                'Impor e-Kinerja: TP dicocokkan otomatis dari teks materi, pertemuan ke & banyak pertemuan terisi otomatis.',
                'Kegiatan di luar KBM: jenis kegiatan ditampilkan ringkas; cetak Buku Jurnal bagian kegiatan dibuat satu lembar per bulan.',
                'Header cetak browser diringkas: judul singkat dan alamat tanpa parameter panjang.',
                'Perbaikan mode gelap: baris tabel yang disorot di lembar putih (Buku Jurnal, jadwal) tetap terang dan terbaca.',
            ],
        ],
        [
            'version' => '0.6.2',
            'date'    => '2026-12-07',
            'notes'   => [
                'Status Sistem: kartu "Update Tersedia" berisi keterangan fitur versi baru dan tombol Update Sekarang langsung di panel Versi aplikasi; juga muncul di daftar "perlu perhatian".',
            ],
        ],
        [
            'version' => '0.6.1',
            'date'    => '2026-12-07',
            'notes'   => [
                'Perbaikan: kalender guru tidak lagi menampilkan kegiatan sekolah ganda — kini sama dengan kalender admin (hanya tahun pelajaran aktif, kegiatan kembar tampil sekali); berlaku juga di dashboard & notifikasi.',
                'Impor backup aktivitas e-Kinerja dari kalender guru: aktivitas mengajar menjadi agenda (kelas, mapel, jam pelajaran), aktivitas lain menjadi kegiatan di luar KBM sesuai tanggal & jam, dengan pratinjau di popup.',
                'Tombol Cadangkan di kalender guru: unduh agenda & kegiatan bulan yang dibuka (Excel) yang dapat diimpor kembali.',
                'Jenis kegiatan baru: Administrasi pembelajaran (modul, prota/promes, laporan).',
            ],
        ],
        [
            'version' => '0.6.0',
            'date'    => '2026-12-07',
            'notes'   => [
                'Kriteria PDBK mengikuti kode kebutuhan khusus Dapodik (A Tunanetra … Q Autis), masing-masing berwarna seperti kode mapel; keterangan di file Excel ABK dikenali otomatis.',
                'Penanda PDBK berwarna di Data Siswa (admin & guru), input nilai, dan rekap nilai, beserta legenda; tanda tidak ikut tercetak.',
                'Impor nilai di Asesmen & Nilai: unduh template kelas, unggah CSV/Excel, lihat pratinjau di popup, lalu simpan.',
                'Asesmen dapat mengukur lebih dari satu TP; judul hanya diisi untuk UH dan Tugas Harian (ATS/AAS berjudul otomatis).',
                'Kode TP disusun otomatis: tabel TP dan urutan ATP mengikuti kode (TP-7.1, 7.2, … 7.10) setiap kali TP ditambah atau diubah.',
                'Riwayat versi menampilkan 5 versi; seri versi lama hanya ditampilkan versi terakhirnya.',
            ],
        ],
        [
            'version' => '0.5.0',
            'date'    => '2026-12-06',
            'notes'   => [
                'Kalender Pendidikan (admin) tampil tahunan seperti kalender Disdik: kisi semua bulan, jumlah agenda per bulan, panel agenda bulan ini, legenda & informasi kalender.',
                'Impor Kalender Pendidikan (CSV/Excel) dengan pratinjau: agenda baru, pindah tanggal lewat kolom "ganti", dan agenda yang sudah sesuai dilewati.',
                'Penanda siswa PDBK/ABK: badge di Data Siswa, daftar hadir, input nilai, dan anggota kelas; saringan PDBK; impor "Tandai Siswa PDBK" langsung dari file Excel daftar ABK sekolah.',
                'Impor Data kini menerima file Excel (.xlsx) selain CSV; kepala tabel di bawah kop surat dikenali otomatis.',
            ],
        ],
        [
            'version' => '0.4.6',
            'date'    => '2026-12-06',
            'notes'   => [
                'Perbaikan: tulisan di Riwayat agenda tidak lagi keluar dari kartu; uraian panjang diringkas dua baris (kalender, dashboard guru, halaman aktivitas).',
            ],
        ],
        [
            'version' => '0.4.5',
            'date'    => '2026-12-06',
            'notes'   => [
                'Tampilan HP & tablet dirapikan: kolom kanan kalender tidak lagi melebar; tabel tampil sebagai kartu berlabel di HP.',
                'Pemilih jam analog 24 jam (lingkar luar 1 sampai 12, lingkar dalam 13 sampai 00) dengan tombol cepat jam pelajaran; di HP tampil di tengah layar.',
                'Urutan ATP otomatis: TP baru langsung bernomor berikutnya, plus tombol "Urutkan ulang otomatis" mengikuti kode TP.',
            ],
        ],
        [
            'version' => '0.4.4',
            'date'    => '2026-12-01',
            'notes'   => [
                'Input jam selalu 24 jam di desktop dengan tampilan baru: bisa diketik (1445 jadi 14:45) atau dipilih dari panel Jam, Menit, dan tombol cepat jam pelajaran.',
                'Kalender & Agenda: kartu Status agenda ringkas (persentase, bilah progres, 4 angka status) dan Daftar kegiatan lebih padat.',
            ],
        ],
        [
            'version' => '0.4.3',
            'date'    => '2026-11-25',
            'notes'   => [
                'Popup kalender lebih ringkas: tombol Tambah diganti tautan "+ Agenda di luar jadwal" dan "+ Kegiatan lain" di bawah tabel; menu Kegiatan Luar KBM di sidebar dihapus.',
                'Dialog konfirmasi berdesain baru; kartu Laporan dengan ikon berwarna.',
                'Status Sistem ditata ulang: kartu ringkasan + detail teknis dalam tab.',
                'Lebih ringan: notifikasi & statistik Status Sistem di-cache, indeks database tambahan, cache browser aset 1 tahun, JS rilis diperkecil.',
            ],
        ],
        [
            'version' => '0.4.2',
            'date'    => '2026-11-25',
            'notes'   => [
                'Perbaikan: tabel kegiatan di luar KBM dipastikan terbuat (migrasi perbaikan tanpa foreign key); galat pembuatan tabel kini ditampilkan, tidak lagi diam.',
                'Status Sistem mendeteksi tabel yang hilang padahal migrasinya tercatat selesai, dengan tombol "Perbaiki struktur database".',
            ],
        ],
        [
            'version' => '0.4.1',
            'date'    => '2026-11-25',
            'notes'   => [
                'Perbaikan: backup sebelum migrasi/pembaruan tidak lagi gagal bila tabel dari versi baru belum dibuat, sehingga "Jalankan migrasi" bisa membuat tabel kegiatan di luar KBM.',
                'Pesan galat backup lebih jelas; laporan pemasangan memberi tahu bila masih ada migrasi yang perlu dijalankan.',
            ],
        ],
        [
            'version' => '0.4.0',
            'date'    => '2026-11-25',
            'notes'   => [
                'Kegiatan di luar KBM: tombol "+ Tambah" di popup kalender kini berisi pilihan Agenda mengajar atau Kegiatan lain (rapat, upacara, piket, pendampingan, pelatihan, kepanitiaan, …).',
                'Form kegiatan lengkap: jenis, nama, jam, tempat, uraian/hasil, dan lampiran bukti; tampil di popup & kotak tanggal kalender.',
                'Buku Jurnal mencetak halaman "Kegiatan di Luar KBM"; laporan guru baru dengan ekspor CSV.',
                'Admin: menu Rekap Kegiatan Guru (ringkasan per guru & daftar kegiatan) dan kolom Kegiatan di dashboard.',
            ],
        ],
        [
            'version' => '0.3.0',
            'date'    => '2026-11-24',
            'notes'   => [
                'Kartu Guru & Pengguna: tombol "Buat kata sandi baru" (ditampilkan sekali dengan ikon mata & salin; pengguna wajib menggantinya saat login).',
                'Status akun Aktif / Nonaktif / Mutasi / Keluar dengan tanggal & keterangan; riwayat agenda & nilai tetap tersimpan.',
                'Grafik agenda per minggu (8 minggu) dan persentase agenda terisi dibanding jadwal semester ini di kartu guru.',
                'Ikon mata untuk melihat kata sandi di halaman login dan semua kolom kata sandi.',
                'Menu admin disusun ulang: submenu Tahun Pelajaran (Semester, Mapel, Kalender) & Data Siswa (Kelas/Rombel, Kelulusan & Kenaikan); Impor Data pindah ke Pengaturan Sistem.',
            ],
        ],
        [
            'version' => '0.2.6',
            'date'    => '2026-11-23',
            'notes'   => [
                'Server production tidak lagi dianggap "mode pengembangan" walau ada folder .git sisa git clone lama; pembaruan tetap dipasang dari paket rilis.',
                'Pesan ganda di kartu versi Status Sistem dirapikan.',
            ],
        ],
        [
            'version' => '0.2.5',
            'date'    => '2026-11-23',
            'notes'   => [
                'TP & CP otomatis tersaring ke semester aktif: daftar TP/CP, halaman ATP/KKTP, dan pilihan CP↔TP terkait (pilih "Semua" untuk melihat seluruhnya).',
                'TP/CP tanpa semester tetap dianggap berlaku di Ganjil & Genap.',
            ],
        ],
        [
            'version' => '0.2.4',
            'date'    => '2026-11-23',
            'notes'   => [
                'Perbaikan pembaruan otomatis: unduhan GitHub yang dialihkan (302) kini diikuti.',
                'Folder vendor ikut diperbarui dari paket rilis; instalasi lama dari repo kode dikenali & diperbarui.',
            ],
        ],
        [
            'version' => '0.2.3',
            'date'    => '2026-11-23',
            'notes'   => [
                'Pembaruan otomatis TANPA token GitHub: aplikasi memperbarui diri dari repo rilis publik (kode development tetap private).',
                'Folder development (clone repo kode) tidak dipasang otomatis; rilis diterbitkan dengan build-release.php --publish.',
            ],
        ],
        [
            'version' => '0.2.2',
            'date'    => '2026-11-23',
            'notes'   => [
                '"Cek & pasang pembaruan": versi/kode baru langsung dipasang otomatis dalam satu klik (dapat dimatikan: appupdate.autoInstall).',
                'Instalasi hasil git clone kini bisa diperbarui dari aplikasi (backup → git pull → migrasi), dengan pengaman bila ada berkas diubah manual.',
            ],
        ],
        [
            'version' => '0.2.1',
            'date'    => '2026-11-23',
            'notes'   => [
                'Menu "Kalender & Agenda": Agenda & Jurnal diisi langsung dari popup tanggal (tampilan tabel: TP, kehadiran, status, Ubah/Hapus).',
                'Semester (Ganjil/Genap/Keduanya) pada CP, TP, unggah CP/TP/ATP/KKTP, dan arsip dokumen; pilihan TP mengikuti semester aktif.',
                'Halaman ATP & KKTP (saringan mapel/kelas/semester, cetak dengan kop) dan rekap Ketercapaian KKTP per semester.',
                'Tombol "Pasang pembaruan" dari GitHub (backup, pasang, migrasi otomatis) dan "Jalankan migrasi" di Status Sistem.',
                'Cek pembaruan juga mendeteksi commit baru; alamat rilis dikunci; pesan token lebih jelas.',
            ],
        ],
        [
            'version' => '0.2.0',
            'date'    => '2026-11-12',
            'notes'   => [
                'Nilai Tugas Harian, aturan "tidak kumpul", dan tab asesmen (Tugas Harian · UH · ATS · AAS).',
                'Menu Penilaian berbentuk pohon di sidebar guru.',
                'Peringatan rombel melebihi 36 peserta didik dan kelas akhir yang belum diluluskan.',
                'Cetak jadwal keseluruhan dengan tulisan lebih besar dan pilihan ukuran kertas.',
                'Galat di Status Sistem dikelompokkan dan bisa ditandai sudah ditangani.',
                'Info versi aplikasi dan pengecekan pembaruan.',
                'Blanko sampul Buku Agenda: default dari admin, guru dapat memakai blanko sendiri.',
                'Unggah CP, TP, ATP & KKTP (data Excel/CSV dengan pratinjau + arsip dokumen PDF/DOCX); tingkat ketercapaian KKTP di input nilai.',
                'Impor Data diperbarui: tanda duplikat & galat per baris di pratinjau sebelum disimpan.',
                'Status Sistem lebih sederhana, header keamanan tambahan, dan pemeriksa keutuhan file pada paket rilis.',
                'Kode mata pelajaran berwarna di daftar mapel, guru, CP, dan TP.',
                'Sinkron Dapodik: Web Service atau berkas ekspor, dengan pratinjau perbedaan sebelum diterapkan.',
                'Pembatas akses (rate limiter) & daftar IP diatur dari .env.',
            ],
        ],
        [
            'version' => '0.1.0',
            'date'    => '2026-10-29',
            'notes'   => [
                'Rilis awal: agenda & jurnal mengajar, jadwal, kalender, asesmen & rekap nilai, impor data, backup.',
            ],
        ],
    ];
}
