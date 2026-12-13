<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\KnowledgeArticle;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TicketDemoSeeder extends Seeder
{
    public function run(): void
    {
        $reporters = User::whereIn('email', [
            'reporter1@example.test', 'reporter2@example.test', 'reporter3@example.test',
        ])->get()->keyBy('email');
        $supports = User::whereIn('email', [
            'support1@example.test', 'support2@example.test',
        ])->get()->keyBy('email');
        for ($number = 1; $number <= 3; $number++) {
            if (!$reporters->get("reporter{$number}@example.test")?->hasRole('reporter')) {
                throw new RuntimeException('Demo reporters are missing. Run DatabaseSeeder first.');
            }
        }
        for ($number = 1; $number <= 2; $number++) {
            if (!$supports->get("support{$number}@example.test")?->hasRole('support')) {
                throw new RuntimeException('Demo support agents are missing. Run DatabaseSeeder first.');
            }
        }

        $cases = [
            [
                'title' => 'Login ditolak setelah reset kata sandi',
                'description' => 'Reporter sudah menyelesaikan reset melalui alur resmi, tetapi kata sandi baru ditolak saat masuk ke aplikasi internal.',
                'category' => 'Authentication', 'priority' => 'high', 'status' => 'closed', 'days' => 27,
                'investigation' => 'Akun aktif; sesi browser lama masih menyimpan keadaan autentikasi sebelum reset.',
                'cause' => 'Sesi browser lama tidak diperbarui setelah reset kata sandi.',
                'fix' => 'Akhiri sesi lama, buka jendela privat, lalu masuk dengan kata sandi baru melalui halaman resmi.',
                'verification' => 'Reporter berhasil masuk kembali dan membuka daftar tiket.',
                'article' => 'Login gagal setelah reset kata sandi',
            ],
            [
                'title' => 'Menu Reports menampilkan Akses Ditolak',
                'description' => 'Reporter dapat melihat tiket sendiri tetapi menerima pesan akses ditolak saat membuka menu Reports.',
                'category' => 'Authentication', 'priority' => 'medium', 'status' => 'resolved', 'days' => 24,
                'investigation' => 'Peran reporter memang tidak memiliki akses Reports; permintaan perubahan akses telah ditinjau.',
                'cause' => 'Peran akun belum sesuai kebutuhan tugas yang disetujui.',
                'fix' => 'Administrator menetapkan peran yang disetujui, kemudian pengguna masuk ulang.',
                'article' => 'Menu laporan menampilkan Akses Ditolak',
            ],
            [
                'title' => 'Dashboard lambat memuat ringkasan tiket',
                'description' => 'Kartu ringkasan muncul sekitar dua puluh detik setelah halaman dibuka pada jam kerja pagi.',
                'category' => 'Application Performance', 'priority' => 'high', 'status' => 'in_progress', 'days' => 19,
                'investigation' => 'Waktu respons endpoint ringkasan meningkat pada jam sibuk; tim sedang meninjau query dan kapasitas.',
                'article' => 'Dashboard lambat saat memuat ringkasan tiket',
            ],
            [
                'title' => 'Tiket baru tidak masuk hitungan Dashboard',
                'description' => 'Tiket berhasil dibuat dan muncul di daftar Tickets, tetapi hitungan Open pada Dashboard belum bertambah.',
                'category' => 'Data Synchronization', 'priority' => 'medium', 'status' => 'resolved', 'days' => 18,
                'investigation' => 'Nomor tiket ditemukan di daftar; ringkasan yang terlihat masih berasal dari sesi halaman lama.',
                'cause' => 'Data ringkasan pada halaman belum dimuat ulang.',
                'fix' => 'Muat ulang Dashboard dan pastikan hitungan mengikuti status tiket terkini.',
                'article' => 'Tiket baru belum muncul di ringkasan Dashboard',
            ],
            [
                'title' => 'Status tiket tidak berubah setelah penugasan',
                'description' => 'Agen Support sudah dipilih, tetapi status tiket pada daftar masih Open setelah penugasan.',
                'category' => 'Data Synchronization', 'priority' => 'medium', 'status' => 'closed', 'days' => 16,
                'investigation' => 'Riwayat menunjukkan penugasan berhasil; perubahan status merupakan langkah terpisah.',
                'cause' => 'Penugasan tidak otomatis mengubah status tiket.',
                'fix' => 'Agen memulai investigasi dan mengubah status sesuai alur Open ke In Progress.',
                'verification' => 'Reporter melihat agen dan status terbaru setelah halaman dimuat ulang.',
                'article' => 'Status tiket belum berubah setelah penugasan',
            ],
            [
                'title' => 'Email notifikasi tiket masuk terlambat',
                'description' => 'Tiket sudah tercatat tetapi email pemberitahuan tiba lebih lambat dari biasanya di akun demo.',
                'category' => 'API Integration', 'priority' => 'medium', 'status' => 'in_progress', 'days' => 14,
                'investigation' => 'Antrean pengiriman meningkat; integrasi email sedang diperiksa tanpa membuka isi pesan pribadi.',
                'article' => 'Email notifikasi tiket masuk terlambat',
            ],
            [
                'title' => 'Daftar Tickets gagal dimuat saat database terputus',
                'description' => 'Navigasi aplikasi dapat dibuka tetapi daftar tiket menampilkan pesan gagal memuat setelah koneksi database terputus.',
                'category' => 'Database Connection', 'priority' => 'critical', 'status' => 'closed', 'days' => 13,
                'investigation' => 'Koneksi aplikasi ke database terputus sementara; tidak ditemukan perubahan data tiket.',
                'cause' => 'Sambungan database lingkungan demo sempat tidak tersedia.',
                'fix' => 'Pulihkan koneksi melalui prosedur infrastruktur dan muat ulang daftar tiket.',
                'verification' => 'Daftar dan detail tiket kembali terbuka; jumlah tiket sesuai sebelum gangguan.',
                'article' => 'Daftar tiket gagal dimuat saat koneksi database terputus',
            ],
            [
                'title' => 'Form tiket ditolak karena kategori tidak tersedia',
                'description' => 'Formulir tetap terbuka dan menampilkan validasi kategori setelah reporter memilih kategori lama dari tab yang belum dimuat ulang.',
                'category' => 'Application Error', 'priority' => 'low', 'status' => 'closed', 'days' => 12,
                'investigation' => 'Kategori pada tab lama sudah tidak tersedia di pilihan formulir terbaru.',
                'cause' => 'Pilihan kategori pada halaman lama tidak lagi valid.',
                'fix' => 'Muat ulang formulir, pilih kategori yang tersedia, dan kirim satu kali.',
                'verification' => 'Reporter berhasil membuat tiket baru tanpa pesan validasi.',
                'article' => 'Form pembuatan tiket gagal terkirim karena validasi',
            ],
            [
                'title' => 'Detail tiket lama terlihat saat pindah nomor tiket',
                'description' => 'Saat berpindah cepat antar detail tiket, judul tiket sebelumnya tampak sesaat sebelum data baru muncul.',
                'category' => 'Application Performance', 'priority' => 'medium', 'status' => 'resolved', 'days' => 11,
                'investigation' => 'Respons permintaan detail lama sempat tiba setelah navigasi ke tiket berikutnya.',
                'cause' => 'Respons pencarian detail yang terlambat belum diabaikan oleh tampilan lama.',
                'fix' => 'Muat ulang detail tiket yang dituju dan verifikasi nomor tiket sebelum tindakan lanjutan.',
                'article' => 'Detail tiket lama terbuka saat berpindah nomor tiket',
            ],
            [
                'title' => 'VPN kantor terputus saat membuka aplikasi internal',
                'description' => 'Koneksi VPN putus beberapa menit setelah tersambung sehingga halaman aplikasi internal gagal dimuat.',
                'category' => 'API Integration', 'priority' => 'high', 'status' => 'in_progress', 'days' => 9,
                'investigation' => 'Tim membandingkan waktu putus VPN dengan log gateway demo dan kondisi jaringan reporter.',
            ],
            [
                'title' => 'Pencarian tiket tidak menemukan nomor yang baru dibuat',
                'description' => 'Reporter menyalin nomor tiket baru tetapi pencarian pertama belum menampilkan hasil.',
                'category' => 'Data Synchronization', 'priority' => 'low', 'status' => 'open', 'days' => 8,
            ],
            [
                'title' => 'Lampiran panduan tidak terbuka dari halaman bantuan',
                'description' => 'Tautan panduan internal mengembalikan halaman tidak ditemukan ketika dibuka dari aplikasi.',
                'category' => 'Application Error', 'priority' => 'low', 'status' => 'open', 'days' => 7,
            ],
            [
                'title' => 'Akun demo terkunci setelah beberapa percobaan masuk',
                'description' => 'Akun demo dibatasi sementara setelah beberapa percobaan masuk yang gagal.',
                'category' => 'Authentication', 'priority' => 'medium', 'status' => 'resolved', 'days' => 6,
                'investigation' => 'Pembatasan sementara terpicu sesuai kebijakan keamanan setelah percobaan gagal berulang.',
                'cause' => 'Terlalu banyak percobaan masuk yang gagal.',
                'fix' => 'Tunggu masa pembatasan berakhir dan gunakan alur reset kata sandi resmi bila diperlukan.',
            ],
            [
                'title' => 'Laporan status tiket menampilkan data sebelum pembaruan',
                'description' => 'Grafik laporan masih menunjukkan angka sebelum tiket terakhir ditutup.',
                'category' => 'Data Synchronization', 'priority' => 'medium', 'status' => 'in_progress', 'days' => 5,
                'investigation' => 'Tim membandingkan waktu pembaruan tiket dengan hasil endpoint laporan.',
            ],
            [
                'title' => 'API kategori mengembalikan respons lambat',
                'description' => 'Pilihan kategori pada form tiket membutuhkan beberapa detik untuk tampil.',
                'category' => 'API Integration', 'priority' => 'medium', 'status' => 'open', 'days' => 4,
            ],
            [
                'title' => 'Halaman detail tiket gagal dibuka saat sesi berakhir',
                'description' => 'Reporter membuka tautan detail tiket dari tab lama setelah sesi aplikasi berakhir.',
                'category' => 'Authentication', 'priority' => 'low', 'status' => 'cancelled', 'days' => 3,
                'cancel_reason' => 'Reporter berhasil masuk ulang; tiket duplikat tidak lagi diperlukan.',
            ],
            [
                'title' => 'Grafik Dashboard kosong sesaat setelah masuk',
                'description' => 'Grafik belum terisi pada pemuatan pertama meskipun daftar tiket dapat dibuka.',
                'category' => 'Application Performance', 'priority' => 'low', 'status' => 'open', 'days' => 2,
            ],
            [
                'title' => 'Riwayat investigasi tiket belum tampil setelah refresh',
                'description' => 'Catatan investigasi terbaru belum terlihat ketika halaman detail dibuka kembali.',
                'category' => 'Database Connection', 'priority' => 'high', 'status' => 'in_progress', 'days' => 1,
                'investigation' => 'Tim memeriksa penyimpanan log dan waktu respons permintaan detail.',
            ],
            [
                'title' => 'Email reset kata sandi tertahan di antrean',
                'description' => 'Akun demo meminta reset kata sandi, tetapi email petunjuk baru diterima setelah beberapa menit.',
                'category' => 'API Integration', 'priority' => 'medium', 'status' => 'resolved', 'days' => 24,
                'investigation' => 'Antrean pengiriman email demo diperiksa tanpa melihat isi pesan pengguna.',
                'cause' => 'Pekerja pengiriman email demo tertunda saat antrean meningkat.',
                'fix' => 'Jalankan ulang pekerja antrean melalui prosedur support dan kirim ulang permintaan reset dari halaman resmi.',
            ],
            [
                'title' => 'Daftar kategori terlambat tampil pada jam sibuk',
                'description' => 'Pilihan kategori pada formulir tiket baru baru muncul beberapa detik setelah modal dibuka.',
                'category' => 'Application Performance', 'priority' => 'medium', 'status' => 'in_progress', 'days' => 19,
                'investigation' => 'Waktu respons endpoint kategori dan beban aplikasi demo sedang dibandingkan.',
            ],
            [
                'title' => 'Status persetujuan belum tersinkron ke portal',
                'description' => 'Reporter melihat status persetujuan lama meskipun perubahan sudah tercatat pada sistem internal demo.',
                'category' => 'Data Synchronization', 'priority' => 'low', 'status' => 'open', 'days' => 19,
            ],
            [
                'title' => 'Tautan SSO kembali ke halaman login',
                'description' => 'Pengguna demo telah masuk melalui SSO, tetapi tautan aplikasi mengarah kembali ke halaman login.',
                'category' => 'Authentication', 'priority' => 'high', 'status' => 'closed', 'days' => 14,
                'investigation' => 'Sesi login dan alamat callback demo diperiksa; tidak ada kredensial yang dicatat.',
                'cause' => 'Callback demo mengarah ke alamat aplikasi yang sudah tidak digunakan.',
                'fix' => 'Perbarui alamat callback sesuai konfigurasi demo yang disetujui dan minta pengguna masuk ulang.',
                'verification' => 'Pengguna demo berhasil membuka aplikasi setelah masuk melalui SSO.',
            ],
            [
                'title' => 'Lampiran laporan gagal diunduh pada browser lama',
                'description' => 'Tombol unduh lampiran laporan tidak merespons pada versi browser demo yang lebih lama.',
                'category' => 'Application Error', 'priority' => 'low', 'status' => 'open', 'days' => 9,
            ],
            [
                'title' => 'Notifikasi tiket ganda setelah halaman dimuat ulang',
                'description' => 'Reporter demo menerima dua pemberitahuan untuk satu tiket setelah halaman dimuat ulang.',
                'category' => 'API Integration', 'priority' => 'medium', 'status' => 'resolved', 'days' => 9,
                'investigation' => 'ID tiket dan waktu dua event notifikasi dibandingkan tanpa membuka data pribadi.',
                'cause' => 'Event notifikasi yang sama diproses dua kali setelah koneksi terputus sementara.',
                'fix' => 'Aktifkan pemeriksaan ID event sebelum mengirim ulang notifikasi dan verifikasi satu pesan per tiket.',
            ],
            [
                'title' => 'Data profil gagal dimuat setelah VPN berpindah jaringan',
                'description' => 'Halaman profil demo menampilkan kesalahan koneksi sesaat setelah VPN berpindah dari Wi-Fi ke jaringan kabel.',
                'category' => 'Database Connection', 'priority' => 'medium', 'status' => 'in_progress', 'days' => 9,
                'investigation' => 'Konektivitas aplikasi dan masa berlaku sesi demo sedang diperiksa setelah perpindahan jaringan.',
            ],
            [
                'title' => 'Filter tanggal laporan belum menampilkan tiket terbaru',
                'description' => 'Tiket yang baru dibuat belum terlihat saat reporter memilih rentang tanggal hari ini pada laporan demo.',
                'category' => 'Data Synchronization', 'priority' => 'low', 'status' => 'open', 'days' => 4,
            ],
            [
                'title' => 'Tabel Tickets lambat memuat halaman terakhir',
                'description' => 'Halaman terakhir daftar tiket demo membutuhkan waktu lebih lama dibanding halaman pertama.',
                'category' => 'Application Performance', 'priority' => 'medium', 'status' => 'in_progress', 'days' => 1,
                'investigation' => 'Waktu query pagination dan ukuran respons halaman terakhir sedang diukur.',
            ],
        ];

        $categories = Category::whereIn('name', array_unique(array_column($cases, 'category')))->get()->keyBy('name');
        $demoArticles = collect(KnowledgeDemoSeeder::articles())->keyBy('title');
        $articleAuthorId = $supports['support1@example.test']->id;
        foreach ($cases as $index => $case) {
            if (!$categories->has($case['category'])) {
                throw new RuntimeException("Demo category {$case['category']} is missing. Run DatabaseSeeder first.");
            }
            $reporter = $reporters["reporter".(($index % 3) + 1).'@example.test'];
            $support = $supports["support".(($index % 2) + 1).'@example.test'];
            $createdAt = now()->subDays($case['days'])->setTime(9 + ($index % 5), 10 + ($index % 40));

            DB::transaction(function () use ($case, $reporter, $support, $categories, $createdAt, $demoArticles, $articleAuthorId) {
                $ticket = Ticket::where('title', $case['title'])
                    ->where('description', $case['description'])
                    ->where('reporter_id', $reporter->id)
                    ->first();
                if (!$ticket) {
                    $number = DB::selectOne("SELECT nextval('incident_ticket_number_seq') AS number")->number;
                    $ticket = Ticket::create([
                        'ticket_number' => 'INC-'.$createdAt->format('Ym').'-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
                        'reporter_id' => $reporter->id,
                        'assigned_to' => in_array($case['status'], ['open', 'cancelled'], true) ? null : $support->id,
                        'category_id' => $categories[$case['category']]->id,
                        'title' => $case['title'],
                        'description' => $case['description'],
                        'priority' => $case['priority'],
                        'status' => $case['status'],
                        'resolved_at' => in_array($case['status'], ['resolved', 'closed'], true) ? $createdAt->copy()->addHours(4) : null,
                        'closed_at' => $case['status'] === 'closed' ? $createdAt->copy()->addHours(6) : null,
                    ]);
                    $ticket->timestamps = false;
                    $ticket->created_at = $createdAt;
                    $ticket->updated_at = $createdAt->copy()->addHours($case['status'] === 'open' ? 0 : 6);
                    $ticket->save();

                    $this->addLog($ticket, $reporter, 'created', 'Ticket created.', null, 'open', $createdAt);
                    if ($case['status'] === 'cancelled') {
                        $this->addLog($ticket, $reporter, 'cancelled', $case['cancel_reason'], 'open', 'cancelled', $createdAt->copy()->addHour());
                    } elseif ($case['status'] !== 'open') {
                        $this->addLog($ticket, $support, 'assigned', 'Assigned to demo support agent.', null, null, $createdAt->copy()->addHour());
                        $this->addLog($ticket, $support, 'status_changed', 'Investigation started.', 'open', 'in_progress', $createdAt->copy()->addHours(2));
                        $this->addLog($ticket, $support, 'investigation', $case['investigation'], null, null, $createdAt->copy()->addHours(3));
                        if (in_array($case['status'], ['resolved', 'closed'], true)) {
                            $resolution = $ticket->resolution()->create([
                                'root_cause' => $case['cause'],
                                'solution' => $case['fix'],
                                'verification_notes' => $case['verification'] ?? null,
                                'resolved_by' => $support->id,
                            ]);
                            $resolution->timestamps = false;
                            $resolution->created_at = $createdAt->copy()->addHours(4);
                            $resolution->updated_at = $createdAt->copy()->addHours($case['status'] === 'closed' ? 6 : 4);
                            $resolution->save();
                            $this->addLog($ticket, $support, 'resolution_recorded', 'Root cause and solution recorded.', null, null, $createdAt->copy()->addHours(4));
                            $this->addLog($ticket, $support, 'status_changed', 'Resolution recorded.', 'in_progress', 'resolved', $createdAt->copy()->addHours(5));
                            if ($case['status'] === 'closed') {
                                $this->addLog($ticket, $support, 'status_changed', $case['verification'], 'resolved', 'closed', $createdAt->copy()->addHours(6));
                            }
                        }
                    }
                }

                if (isset($case['article']) && $demoArticles->has($case['article'])) {
                    $demoArticle = $demoArticles[$case['article']];
                    KnowledgeArticle::where('title', $demoArticle['title'])
                        ->where('created_by', $articleAuthorId)
                        ->where('category_id', $categories[$demoArticle['category']]->id)
                        ->where('problem', $demoArticle['problem'])
                        ->where('checks', $demoArticle['checks'])
                        ->where('solution', $demoArticle['solution'])
                        ->whereNull('ticket_id')
                        ->update(['ticket_id' => $ticket->id]);
                }
            });
        }
    }

    private function addLog(Ticket $ticket, User $user, string $action, string $notes, ?string $previous, ?string $next, $createdAt): void
    {
        $log = $ticket->logs()->create([
            'user_id' => $user->id,
            'action' => $action,
            'notes' => $notes,
            'previous_status' => $previous,
            'new_status' => $next,
        ]);
        $log->timestamps = false;
        $log->created_at = $createdAt;
        $log->updated_at = $createdAt;
        $log->save();
    }
}
