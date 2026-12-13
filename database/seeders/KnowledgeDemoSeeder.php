<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\KnowledgeArticle;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class KnowledgeDemoSeeder extends Seeder
{
    public function run(): void
    {
        $author = User::where('email', 'support1@example.test')->first();
        if (!$author || !$author->hasRole('support')) {
            throw new RuntimeException('Run DatabaseSeeder first to create the demo support account.');
        }

        $articles = self::articles();

        $categoryNames = array_unique(array_column($articles, 'category'));
        $categories = Category::whereIn('name', $categoryNames)->get()->keyBy('name');
        foreach ($categoryNames as $name) {
            if (!$categories->has($name)) {
                throw new RuntimeException("Demo category {$name} is missing. Run DatabaseSeeder first.");
            }
        }

        foreach ($articles as $article) {
            $stored = KnowledgeArticle::withTrashed()->firstOrCreate(
                ['created_by' => $author->id, 'title' => $article['title']],
                [
                    'category_id' => $categories[$article['category']]->id,
                    'ticket_id' => null,
                    'problem' => $article['problem'],
                    'checks' => $article['checks'],
                    'solution' => $article['solution'],
                ],
            );

            $oldSolution = "Pemeriksaan:\n{$article['checks']}\n\nSolusi:\n{$article['solution']}";
            if (!$stored->trashed()
                && $stored->problem === $article['problem']
                && $stored->category_id === $categories[$article['category']]->id
                && $stored->checks === null
                && $stored->solution === $oldSolution) {
                $stored->update([
                    'checks' => $article['checks'],
                    'solution' => $article['solution'],
                ]);
            }
        }
    }

    public static function articles(): array
    {
        return [
            [
                'category' => 'Authentication',
                'title' => 'Login gagal setelah reset kata sandi',
                'problem' => 'Pengguna menerima konfirmasi reset, tetapi kata sandi baru tetap ditolak pada halaman masuk.',
                'checks' => "1. Pastikan pengguna membuka alamat aplikasi internal yang benar dan memakai email akun demo yang sesuai.\n2. Periksa apakah akun masih aktif dan tidak sedang dibatasi karena percobaan masuk berulang.",
                'solution' => "1. Minta pengguna menyelesaikan alur reset kata sandi resmi sekali lagi setelah masa pembatasan berakhir.\n2. Coba masuk di jendela privat untuk mengesampingkan data browser lama. Jangan meminta pengguna membagikan kata sandi atau kode verifikasi.",
            ],
            [
                'category' => 'Authentication',
                'title' => 'Menu laporan menampilkan Akses Ditolak',
                'problem' => 'Menu laporan tidak dapat dibuka meskipun pengguna dapat masuk dan melihat tiketnya.',
                'checks' => "1. Periksa peran akun pada halaman profil atau konsol administrasi demo.\n2. Bandingkan hak akses yang dibutuhkan menu laporan dengan peran akun tersebut.",
                'solution' => "1. Jika akses memang diperlukan, minta administrator meninjau dan menetapkan peran yang sesuai melalui prosedur persetujuan.\n2. Minta pengguna masuk ulang setelah perubahan peran. Jangan meminjam akun administrator.",
            ],
            [
                'category' => 'Application Performance',
                'title' => 'Dashboard lambat saat memuat ringkasan tiket',
                'problem' => 'Kartu ringkasan dan grafik muncul terlambat, sementara halaman lain masih dapat dibuka.',
                'checks' => "1. Catat waktu kejadian dan periksa apakah kelambatan juga dialami pengguna lain.\n2. Periksa waktu respons endpoint laporan dan kondisi koneksi jaringan pada lingkungan demo.",
                'solution' => "1. Muat ulang halaman setelah koneksi stabil dan hindari beberapa permintaan identik secara bersamaan.\n2. Jika waktu respons tetap tinggi, teruskan catatan waktu dan hasil pemeriksaan ke tim aplikasi untuk analisis query dan kapasitas.",
            ],
            [
                'category' => 'Data Synchronization',
                'title' => 'Tiket baru belum muncul di ringkasan Dashboard',
                'problem' => 'Tiket sudah berhasil dibuat dan memiliki nomor, tetapi hitungan pada Dashboard masih tampak lama.',
                'checks' => "1. Cari nomor tiket pada daftar Tickets dan pastikan tiket terlihat oleh akun yang membuatnya.\n2. Periksa apakah Dashboard belum dimuat ulang atau filter daftar masih aktif.",
                'solution' => "1. Muat ulang Dashboard untuk mengambil ringkasan terbaru.\n2. Jika tiket ada di daftar tetapi tetap tidak masuk hitungan, catat nomor tiket demo dan waktu kejadian untuk pemeriksaan endpoint ringkasan.",
            ],
            [
                'category' => 'Data Synchronization',
                'title' => 'Status tiket belum berubah setelah penugasan',
                'problem' => 'Petugas telah memilih agen, tetapi daftar tiket masih menampilkan status sebelumnya.',
                'checks' => "1. Buka detail tiket dan periksa agen yang ditugaskan serta riwayat aktivitas.\n2. Pastikan aksi penugasan berhasil tanpa pesan validasi atau gangguan jaringan.",
                'solution' => "1. Muat ulang detail dan daftar tiket agar keduanya mengambil data terbaru.\n2. Jika penugasan tersimpan tetapi status tetap salah, teruskan nomor tiket demo dan langkah reproduksi ke tim aplikasi; jangan mengubah status berulang kali tanpa verifikasi.",
            ],
            [
                'category' => 'API Integration',
                'title' => 'Email notifikasi tiket masuk terlambat',
                'problem' => 'Tiket sudah tercatat di aplikasi, tetapi email pemberitahuan belum diterima beberapa menit kemudian.',
                'checks' => "1. Pastikan tiket benar-benar tersimpan dan alamat penerima pada akun demo sesuai.\n2. Periksa antrean pengiriman dan log integrasi email pada lingkungan demo tanpa membuka isi pesan pribadi.",
                'solution' => "1. Jika antrean tertunda, lanjutkan pemrosesan melalui prosedur operasional yang berlaku.\n2. Pantau pengiriman ulang dan eskalasi bila kegagalan berulang. Jangan membuat tiket duplikat hanya untuk memicu email.",
            ],
            [
                'category' => 'Database Connection',
                'title' => 'Daftar tiket gagal dimuat saat koneksi database terputus',
                'problem' => 'Halaman Tickets menampilkan pesan gagal memuat data, sedangkan navigasi aplikasi masih terbuka.',
                'checks' => "1. Pastikan gangguan terjadi pada beberapa akun demo dan catat waktu permintaan.\n2. Periksa kesehatan koneksi aplikasi ke database dan pesan kesalahan yang sudah disanitasi.",
                'solution' => "1. Pulihkan koneksi melalui prosedur infrastruktur yang berlaku, lalu muat ulang daftar tiket.\n2. Jika koneksi kembali tetapi data tetap gagal dimuat, eskalasi dengan waktu kejadian dan identitas lingkungan demo.",
            ],
            [
                'category' => 'Application Error',
                'title' => 'Form pembuatan tiket gagal terkirim karena validasi',
                'problem' => 'Tombol Create ticket ditekan, tetapi formulir tetap terbuka dan salah satu kolom menampilkan pesan kesalahan.',
                'checks' => "1. Baca pesan validasi pada kolom judul, kategori, prioritas, atau deskripsi.\n2. Pastikan kategori yang dipilih masih tersedia dan teks wajib tidak kosong.",
                'solution' => "1. Perbaiki kolom yang ditandai, lalu kirim formulir satu kali.\n2. Jika semua kolom valid tetapi pesan tetap muncul, catat langkah reproduksi dan waktu kejadian untuk tim aplikasi.",
            ],
            [
                'category' => 'Application Performance',
                'title' => 'Detail tiket lama terbuka saat berpindah nomor tiket',
                'problem' => 'Setelah membuka tiket lain dengan cepat, judul atau riwayat yang tampil sesaat masih milik tiket sebelumnya.',
                'checks' => "1. Periksa nomor tiket pada alamat halaman dan bandingkan dengan judul serta riwayat yang tampil.\n2. Ulangi perpindahan antar tiket demo untuk memastikan masalah dapat direproduksi.",
                'solution' => "1. Muat ulang halaman detail agar data diambil untuk nomor tiket yang benar.\n2. Jika berulang, laporkan kedua nomor tiket demo dan urutan navigasi ke tim aplikasi untuk pemeriksaan respons permintaan yang datang terlambat.",
            ],
        ];
    }
}
