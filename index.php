<?php
// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

declare(strict_types=1);
session_start();
date_default_timezone_set('Asia/Jakarta');

// ============================================================
// KONFIGURASI — ubah sesuai server Anda
// ============================================================
$cfg = [
    'db_host'            => 'localhost',
    'db_name'            => 'devoir_mbg',
    'db_user'            => 'devoir_mbg',
    'db_pass'            => 'Radhitya*27',
    'stok_rendah_persen' => 20,
];

// ============================================================
// KONEKSI PDO (MySQL/MariaDB via phpMyAdmin)
// ============================================================
try {
    $pdo = new PDO(
        "mysql:host={$cfg['db_host']};dbname={$cfg['db_name']};charset=utf8mb4",
        $cfg['db_user'],
        $cfg['db_pass'],
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    die('Koneksi DB gagal: ' . htmlspecialchars($e->getMessage()));
}

// ============================================================
// HELPER
// ============================================================
function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function redirect(string $u): never { header("Location: $u"); exit; }
function flash(string $t, string $m): void { $_SESSION['flash'] = ['t'=>$t,'m'=>$m]; }
function flash_out(): void {
    if (empty($_SESSION['flash'])) return;
    $f = $_SESSION['flash']; unset($_SESSION['flash']);
    echo '<div class="alert alert-' . e($f['t']) . '">' . e($f['m']) . '</div>';
}
function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . csrf() . '">'; }
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['_csrf'] ?? '')) {
        http_response_code(419); die('CSRF token tidak valid. Muat ulang halaman.');
    }
}
function status_badge(string $s): string {
    $map = ['direncanakan'=>'gray','dikirim'=>'blue','diterima'=>'green','diterima_sebagian'=>'yellow','dibatalkan'=>'red'];
    return '<span class="badge badge-' . ($map[$s] ?? 'gray') . '">' . e(ucwords(str_replace('_',' ',$s))) . '</span>';
}
function post(string $k, $d = ''): string { return (string)($_POST[$k] ?? $d); }
function date_filter_sql(string $value): string {
    $value = trim($value);
    foreach (['d/m/Y', 'Y-m-d'] as $format) {
        $date = DateTime::createFromFormat('!' . $format, $value);
        if ($date && $date->format($format) === $value) return $date->format('Y-m-d');
    }
    return '';
}
function date_filter_display(string $value): string {
    $sql = date_filter_sql($value);
    return $sql ? DateTime::createFromFormat('!Y-m-d', $sql)->format('d/m/Y') : '';
}

// ============================================================
// ROUTING PARAMS
// ============================================================
$page   = $_GET['page']   ?? 'dashboard';
$action = $_GET['action'] ?? 'index';
$id     = $_GET['id']     ?? null;

// ============================================================
// CSV EXPORT — harus sebelum HTML output
// ============================================================
if (($_GET['export'] ?? '') === 'csv' && $page === 'laporan') {
    $jenis = $_GET['jenis'] ?? 'porsi';
    $tgl_a = $_GET['tgl_awal']  ?? date('Y-m-01');
    $tgl_z = $_GET['tgl_akhir'] ?? date('Y-m-d');

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-' . $jenis . '-' . date('Ymd-His') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');

    $csv = static fn(array $row) => fputcsv($out, $row, ',', '"', '');

    if ($jenis === 'porsi') {
        $csv(['Tanggal','Sekolah','Menu','SPPG','Porsi Dikirim','Porsi Diterima','Status']);
        $st = $pdo->prepare("SELECT p.tanggal, s.nama_sekolah, m.nama_menu, d.nama_dapur, p.porsi_dikirim, p.porsi_diterima, p.status
            FROM pengiriman_harian p
            JOIN sekolah s ON s.id_sekolah=p.id_sekolah
            JOIN paket_menu m ON m.id_menu=p.id_menu
            JOIN dapur_umum d ON d.id_dapur=p.id_dapur
            WHERE p.tanggal BETWEEN ? AND ? ORDER BY p.tanggal, s.nama_sekolah");
        $st->execute([$tgl_a, $tgl_z]);
        while ($r = $st->fetch()) $csv(array_values($r));
    } elseif ($jenis === 'alergi') {
        $csv(['Nama Siswa','Sekolah','Kelas','Bahan Alergi','Keterangan']);
        $st = $pdo->query("SELECT s.nama_siswa, sk.nama_sekolah, s.kelas, b.nama_bahan, a.keterangan
            FROM alergi_siswa a
            INNER JOIN siswa s ON s.id_sekolah = a.id_sekolah AND s.id_siswa = a.id_siswa
            INNER JOIN sekolah sk ON sk.id_sekolah = a.id_sekolah
            INNER JOIN bahan_baku b ON b.id_bahan = a.id_bahan
            ORDER BY sk.nama_sekolah, s.kelas, s.nama_siswa, b.nama_bahan");
        while ($r = $st->fetch()) $csv(array_values($r));
    } elseif ($jenis === 'kebutuhan') {
        $csv(['Bahan','Satuan','Total Kebutuhan']);
        $st = $pdo->prepare("SELECT b.nama_bahan, b.satuan, SUM(dmb.jumlah_per_porsi * p.porsi_dikirim) AS total
            FROM pengiriman_harian p
            INNER JOIN detail_menu_bahan dmb ON dmb.id_menu = p.id_menu
            INNER JOIN bahan_baku b ON b.id_bahan = dmb.id_bahan
            WHERE p.tanggal BETWEEN ? AND ? AND p.status <> 'dibatalkan'
            GROUP BY b.id_bahan, b.nama_bahan, b.satuan ORDER BY b.nama_bahan");
        $st->execute([$tgl_a, $tgl_z]);
        while ($r = $st->fetch()) $csv(array_values($r));
    } elseif ($jenis === 'belum') {
        $hari = $_GET['tanggal'] ?? date('Y-m-d');
        $csv(['Sekolah','Jenjang']);
        $st = $pdo->prepare("SELECT s.nama_sekolah, s.jenjang
            FROM sekolah s
            LEFT JOIN pengiriman_harian p ON p.id_sekolah = s.id_sekolah AND p.tanggal = ? AND p.status <> 'dibatalkan'
            WHERE p.id_pengiriman IS NULL ORDER BY s.nama_sekolah");
        $st->execute([$hari]);
        while ($r = $st->fetch()) $csv(array_values($r));
    } elseif ($jenis === 'pemakaian') {
        $csv(['Tanggal','Bahan','Satuan','Total Keluar','Referensi']);
        $st = $pdo->prepare("SELECT t.tanggal, b.nama_bahan, b.satuan, SUM(t.jumlah) AS total,
            GROUP_CONCAT(t.referensi SEPARATOR '; ') AS refs
            FROM stok_transaksi t JOIN bahan_baku b ON b.id_bahan=t.id_bahan
            WHERE t.tipe='keluar' AND t.tanggal BETWEEN ? AND ?
            GROUP BY t.tanggal, b.id_bahan ORDER BY t.tanggal, b.nama_bahan");
        $st->execute([$tgl_a, $tgl_z]);
        while ($r = $st->fetch()) $csv(array_values($r));
    } else {
        $csv(['Tanggal','Bahan','Tipe','Jumlah','Referensi','Keterangan']);
        $st = $pdo->prepare("SELECT t.tanggal, b.nama_bahan, t.tipe, t.jumlah, t.referensi, t.keterangan
            FROM stok_transaksi t JOIN bahan_baku b ON b.id_bahan=t.id_bahan
            WHERE t.tanggal BETWEEN ? AND ? ORDER BY t.tanggal DESC, t.id_transaksi DESC");
        $st->execute([$tgl_a, $tgl_z]);
        while ($r = $st->fetch()) $csv(array_values($r));
    }
    fclose($out);
    exit;
}

// ============================================================
// POST HANDLER
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $back = $_SERVER['HTTP_REFERER'] ?? '?';
    try {
        switch ($action) {
            // ---- SEKOLAH ----
            case 'sekolah_store':
                $pdo->prepare("INSERT INTO sekolah (nama_sekolah, alamat, jenjang) VALUES (?,?,?)")
                    ->execute([post('nama_sekolah'), post('alamat'), post('jenjang')]);
                flash('success', 'Sekolah ditambahkan.'); redirect('?page=sekolah');

            case 'sekolah_update':
                $pdo->prepare("UPDATE sekolah SET nama_sekolah=?, alamat=?, jenjang=? WHERE id_sekolah=?")
                    ->execute([post('nama_sekolah'), post('alamat'), post('jenjang'), (int)$_POST['id_sekolah']]);
                flash('success', 'Sekolah diperbarui.'); redirect('?page=sekolah');

            case 'sekolah_destroy':
                $pdo->prepare("DELETE FROM sekolah WHERE id_sekolah=?")->execute([(int)$_POST['id_sekolah']]);
                flash('success', 'Sekolah dihapus.'); redirect('?page=sekolah');

            // ---- SISWA (composite key!) ----
            case 'siswa_store':
                $pdo->prepare("INSERT INTO siswa (id_sekolah, id_siswa, nama_siswa, kelas) VALUES (?,?,?,?)")
                    ->execute([(int)$_POST['id_sekolah'], (int)$_POST['id_siswa'], post('nama_siswa'), post('kelas')]);
                flash('success', 'Siswa ditambahkan.'); redirect('?page=siswa');

            case 'siswa_update':
                $pdo->prepare("UPDATE siswa SET nama_siswa=?, kelas=? WHERE id_sekolah=? AND id_siswa=?")
                    ->execute([post('nama_siswa'), post('kelas'), (int)$_POST['id_sekolah'], (int)$_POST['id_siswa']]);
                flash('success', 'Siswa diperbarui.'); redirect('?page=siswa');

            case 'siswa_destroy':
                $pdo->prepare("DELETE FROM siswa WHERE id_sekolah=? AND id_siswa=?")
                    ->execute([(int)$_POST['id_sekolah'], (int)$_POST['id_siswa']]);
                flash('success', 'Siswa dihapus.'); redirect('?page=siswa');

            // ---- ALERGI ----
            case 'alergi_store':
                $pdo->prepare("INSERT INTO alergi_siswa (id_sekolah, id_siswa, id_bahan, keterangan) VALUES (?,?,?,?)")
                    ->execute([(int)$_POST['id_sekolah'], (int)$_POST['id_siswa'], (int)$_POST['id_bahan'], post('keterangan') ?: null]);
                flash('success', 'Alergi dicatat.');
                redirect("?page=siswa&action=show&id_sekolah={$_POST['id_sekolah']}&id_siswa={$_POST['id_siswa']}");

            case 'alergi_destroy':
                $pdo->prepare("DELETE FROM alergi_siswa WHERE id_sekolah=? AND id_siswa=? AND id_bahan=?")
                    ->execute([(int)$_POST['id_sekolah'], (int)$_POST['id_siswa'], (int)$_POST['id_bahan']]);
                flash('success', 'Alergi dihapus.');
                redirect("?page=siswa&action=show&id_sekolah={$_POST['id_sekolah']}&id_siswa={$_POST['id_siswa']}");

            // ---- BAHAN ----
            case 'bahan_store':
                $pdo->prepare("INSERT INTO bahan_baku (nama_bahan, satuan) VALUES (?,?)")
                    ->execute([post('nama_bahan'), post('satuan')]);
                flash('success', 'Bahan ditambahkan.'); redirect($page === 'stok' ? '?page=stok' : '?page=bahan');

            case 'bahan_update':
                $pdo->prepare("UPDATE bahan_baku SET nama_bahan=?, satuan=? WHERE id_bahan=?")
                    ->execute([post('nama_bahan'), post('satuan'), (int)$_POST['id_bahan']]);
                flash('success', 'Bahan diperbarui.'); redirect('?page=bahan');

            case 'bahan_destroy':
                $pdo->prepare("DELETE FROM bahan_baku WHERE id_bahan=?")->execute([(int)$_POST['id_bahan']]);
                flash('success', 'Bahan dihapus.'); redirect('?page=bahan');

            case 'bahan_stok':
                // INSERT ke ledger; stok di-update OTOMATIS oleh trigger DB
                $tipe = post('tipe');
                if (!in_array($tipe, ['masuk','keluar','koreksi'], true)) throw new Exception('Tipe tidak valid');
                $jumlah = (float)post('jumlah');
                if ($jumlah <= 0) throw new Exception('Jumlah harus > 0');
                $pdo->prepare("INSERT INTO stok_transaksi (id_bahan, tanggal, tipe, jumlah, referensi, keterangan) VALUES (?,?,?,?,?,?)")
                    ->execute([(int)$_POST['id_bahan'], post('tanggal') ?: date('Y-m-d'), $tipe, $jumlah,
                               post('referensi') ?: null, post('keterangan') ?: null]);
                flash('success', 'Transaksi stok dicatat.');
                redirect('?page=bahan&action=show&id=' . (int)$_POST['id_bahan']);

            // ---- MENU ----
            case 'menu_store':
                $pdo->prepare("INSERT INTO paket_menu (nama_menu, kalori, deskripsi) VALUES (?,?,?)")
                    ->execute([post('nama_menu'), post('kalori') ?: null, post('deskripsi') ?: null]);
                flash('success', 'Menu ditambahkan.'); redirect('?page=menu');

            case 'menu_update':
                $pdo->prepare("UPDATE paket_menu SET nama_menu=?, kalori=?, deskripsi=? WHERE id_menu=?")
                    ->execute([post('nama_menu'), post('kalori') ?: null, post('deskripsi') ?: null, (int)$_POST['id_menu']]);
                flash('success', 'Menu diperbarui.'); redirect('?page=menu');

            case 'menu_destroy':
                $pdo->prepare("DELETE FROM paket_menu WHERE id_menu=?")->execute([(int)$_POST['id_menu']]);
                flash('success', 'Menu dihapus.'); redirect('?page=menu');

            case 'menu_resep_store':
                $pdo->prepare("INSERT INTO detail_menu_bahan (id_menu, id_bahan, jumlah_per_porsi) VALUES (?,?,?)")
                    ->execute([(int)$_POST['id_menu'], (int)$_POST['id_bahan'], (float)post('jumlah_per_porsi')]);
                flash('success', 'Bahan ditambahkan ke resep.');
                redirect('?page=menu&action=show&id=' . (int)$_POST['id_menu']);

            case 'menu_resep_destroy':
                $pdo->prepare("DELETE FROM detail_menu_bahan WHERE id_menu=? AND id_bahan=?")
                    ->execute([(int)$_POST['id_menu'], (int)$_POST['id_bahan']]);
                flash('success', 'Bahan dihapus dari resep.');
                redirect('?page=menu&action=show&id=' . (int)$_POST['id_menu']);

            // ---- DAPUR / SPPG ----
            case 'dapur_store':
                $pdo->prepare("INSERT INTO dapur_umum (nama_dapur, alamat, kapasitas_porsi) VALUES (?,?,?)")
                    ->execute([post('nama_dapur'), post('alamat'), (int)$_POST['kapasitas_porsi']]);
                flash('success', 'SPPG ditambahkan.'); redirect('?page=dapur');

            case 'dapur_update':
                $pdo->prepare("UPDATE dapur_umum SET nama_dapur=?, alamat=?, kapasitas_porsi=? WHERE id_dapur=?")
                    ->execute([post('nama_dapur'), post('alamat'), (int)$_POST['kapasitas_porsi'], (int)$_POST['id_dapur']]);
                flash('success', 'SPPG diperbarui.'); redirect('?page=dapur');

            case 'dapur_destroy':
                $pdo->prepare("DELETE FROM dapur_umum WHERE id_dapur=?")->execute([(int)$_POST['id_dapur']]);
                flash('success', 'SPPG dihapus.'); redirect('?page=dapur');

            // ---- PENGIRIMAN ----
            case 'pengiriman_store':
                $pdo->beginTransaction();
                $pdo->prepare("INSERT INTO pengiriman_harian (tanggal, id_dapur, id_sekolah, id_menu, porsi_dikirim, porsi_diterima, status)
                    VALUES (?,?,?,?,?,NULL,'dikirim')")
                    ->execute([post('tanggal'), (int)$_POST['id_dapur'], (int)$_POST['id_sekolah'], (int)$_POST['id_menu'], (int)$_POST['porsi_dikirim']]);
                $id_p = (int)$pdo->lastInsertId();

                if (!empty($_POST['catat_pemakaian'])) {
                    $resep = $pdo->prepare("SELECT id_bahan, jumlah_per_porsi FROM detail_menu_bahan WHERE id_menu=?");
                    $resep->execute([(int)$_POST['id_menu']]);
                    $ins = $pdo->prepare("INSERT INTO stok_transaksi (id_bahan, tanggal, tipe, jumlah, referensi, keterangan)
                        VALUES (?,?,'keluar',?,?,'Auto dari pengiriman')");
                    foreach ($resep as $r) {
                        $jumlah = round((float)$r['jumlah_per_porsi'] * (int)$_POST['porsi_dikirim'], 2);
                        if ($jumlah > 0) $ins->execute([$r['id_bahan'], post('tanggal'), $jumlah, "pengiriman:$id_p"]);
                    }
                }
                $pdo->commit();
                flash('success', 'Pengiriman dicatat.');
                redirect('?page=pengiriman&action=show&id=' . $id_p);

            case 'pengiriman_terima':
                $id_p = (int)$_POST['id_pengiriman'];
                $st = $pdo->prepare("SELECT * FROM pengiriman_harian WHERE id_pengiriman=?");
                $st->execute([$id_p]);
                $p = $st->fetch() ?: throw new Exception('Pengiriman tidak ditemukan');
                if (!in_array($p['status'], ['direncanakan','dikirim'], true))
                    throw new Exception('Status tidak mengizinkan penerimaan');
                $porsi = (int)$_POST['porsi_diterima'];
                if ($porsi < 0 || $porsi > (int)$p['porsi_dikirim'])
                    throw new Exception('Porsi diterima tidak valid');
                $status = ($porsi === (int)$p['porsi_dikirim']) ? 'diterima' : 'diterima_sebagian';
                $pdo->prepare("UPDATE pengiriman_harian SET porsi_diterima=?, status=? WHERE id_pengiriman=?")
                    ->execute([$porsi, $status, $id_p]);
                flash('success', 'Penerimaan dicatat.');
                redirect("?page=pengiriman&action=show&id=$id_p");

            case 'pengiriman_batal':
                $pdo->beginTransaction();
                $id_p = (int)$_POST['id_pengiriman'];
                $st = $pdo->prepare("SELECT * FROM pengiriman_harian WHERE id_pengiriman=?");
                $st->execute([$id_p]);
                $p = $st->fetch() ?: throw new Exception('Pengiriman tidak ditemukan');
                if (!in_array($p['status'], ['direncanakan','dikirim'], true))
                    throw new Exception('Status tidak mengizinkan pembatalan');

                $pdo->prepare("UPDATE pengiriman_harian SET status='dibatalkan' WHERE id_pengiriman=?")->execute([$id_p]);

                // Kembalikan stok jika ada pengurangan otomatis dari pengiriman ini
                $ref = "pengiriman:$id_p";
                $st = $pdo->prepare("SELECT id_bahan, jumlah FROM stok_transaksi WHERE referensi=? AND tipe='keluar'");
                $st->execute([$ref]);
                $existing = $st->fetchAll();
                if ($existing) {
                    $ins = $pdo->prepare("INSERT INTO stok_transaksi (id_bahan, tanggal, tipe, jumlah, referensi, keterangan)
                        VALUES (?,?,'masuk',?,?,'Pembatalan pengiriman')");
                    $tgl_batal = date('Y-m-d');
                    foreach ($existing as $e) $ins->execute([$e['id_bahan'], $tgl_batal, $e['jumlah'], "$ref:batal"]);
                }
                $pdo->commit();
                flash('success', 'Pengiriman dibatalkan & stok dikembalikan.');
                redirect("?page=pengiriman&action=show&id=$id_p");

            default:
                throw new Exception('Aksi tidak dikenal: ' . $action);
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $m = $ex->getMessage();
        if (stripos($m, 'foreign key') !== false)     flash('error', 'Tidak bisa dihapus: masih dipakai tabel lain.');
        elseif (stripos($m, 'Duplicate') !== false || stripos($m, 'UNIQUE constraint') !== false)
                                                      flash('error', 'Data duplikat (ID atau nama sudah dipakai).');
        elseif (stripos($m, 'CHECK') !== false)       flash('error', 'Operasi ditolak: constraint validasi gagal.');
        else                                          flash('error', 'Error DB: ' . $m);
        redirect($back);
    } catch (\Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('error', $ex->getMessage());
        redirect($back);
    }
}

// ============================================================
// RENDER FUNCTIONS
// ============================================================

function render_dashboard(PDO $pdo): void {
    $today = date('Y-m-d');
    
    // Statistik Pengiriman Hari Ini
    $st = $pdo->prepare("SELECT 
        COALESCE(SUM(CASE WHEN status IN ('dikirim','diterima','diterima_sebagian') THEN porsi_dikirim END),0) AS dikirim,
        COALESCE(SUM(CASE WHEN status IN ('diterima','diterima_sebagian') THEN porsi_diterima END),0) AS diterima,
        COUNT(*) AS total FROM pengiriman_harian WHERE tanggal=?");
    $st->execute([$today]);
    $delivery = $st->fetch();

    // Rangkuman Modul
    $stats = [
        'sekolah' => $pdo->query("SELECT COUNT(*) FROM sekolah")->fetchColumn(),
        'siswa'   => $pdo->query("SELECT COUNT(*) FROM siswa")->fetchColumn(),
        'menu'    => $pdo->query("SELECT COUNT(*) FROM paket_menu")->fetchColumn(),
        'dapur'   => $pdo->query("SELECT COUNT(*) FROM dapur_umum")->fetchColumn(),
        'bahan'   => $pdo->query("SELECT COUNT(*) FROM bahan_baku")->fetchColumn(),
        'alergi'  => $pdo->query("SELECT COUNT(DISTINCT CONCAT(id_sekolah,'-',id_siswa)) FROM alergi_siswa")->fetchColumn(),
    ];

    $stok_rendah = $pdo->query("SELECT nama_bahan, stok, satuan FROM bahan_baku WHERE stok < 15 ORDER BY stok ASC LIMIT 5")->fetchAll();
    $recent = $pdo->query("SELECT p.*, s.nama_sekolah, m.nama_menu FROM pengiriman_harian p 
        JOIN sekolah s ON s.id_sekolah=p.id_sekolah JOIN paket_menu m ON m.id_menu=p.id_menu 
        ORDER BY p.tanggal DESC, p.id_pengiriman DESC LIMIT 5")->fetchAll();
    ?>
    <div class="mb-2">
        <h1>Dashboard Monitor MBG</h1>
        <p class="text-muted">Pantau distribusi makan bergizi dan ketersediaan stok secara real-time.</p>
    </div>

    <!-- Stats Grid Utama -->
    <div class="grid mb-2" style="grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));">
        <div class="stat" style="border-left: 4px solid var(--pri);">
            <div class="stat-label">🚀 Pengiriman Hari Ini</div>
            <div class="stat-value"><?= number_format((float)$delivery['dikirim']) ?> <span style="font-size: 0.9rem; font-weight: normal; color: var(--muted);">porsi</span></div>
            <div class="text-muted">Diterima: <?= number_format((float)$delivery['diterima']) ?> porsi</div>
        </div>
        <div class="stat" style="border-left: 4px solid var(--acc);">
            <div class="stat-label">🎓 Total Siswa</div>
            <div class="stat-value"><?= number_format((float)$stats['siswa']) ?></div>
            <div class="text-muted">Tersebar di <?= $stats['sekolah'] ?> sekolah</div>
        </div>
        <div class="stat" style="border-left: 4px solid var(--warn);">
            <div class="stat-label">🍱 Varian Menu</div>
            <div class="stat-value"><?= $stats['menu'] ?></div>
            <div class="text-muted">Aktif digunakan di seluruh SPPG</div>
        </div>
        <div class="stat" style="border-left: 4px solid var(--err);">
            <div class="stat-label">⚠️ Perhatian Alergi</div>
            <div class="stat-value"><?= $stats['alergi'] ?></div>
            <div class="text-muted">Siswa memiliki pantangan bahan</div>
        </div>
    </div>

    <div class="grid dash-cols" style="gap: 16px;">
        <!-- Kolom Kiri: Aktivitas -->
        <div>
            <div class="card">
                <div class="flex justify-between mb-2">
                    <h2>Pengiriman Terbaru</h2>
                    <a href="?page=pengiriman" class="btn btn-secondary btn-sm">Lihat Semua</a>
                </div>
                <?php if (!$recent): ?><p class="text-muted">Belum ada pengiriman.</p>
                <?php else: ?>
                <div class="recent-grid">
                    <?php foreach ($recent as $p): ?>
                    <div class="recent-item">
                        <div class="recent-top">
                            <strong><?= e($p['nama_sekolah']) ?></strong>
                            <?= status_badge($p['status']) ?>
                        </div>
                        <div class="recent-meta">
                            <span><?= e($p['tanggal']) ?></span>
                            <span><?= e($p['nama_menu']) ?></span>
                        </div>
                    </div>
                    <?php endforeach ?>
                </div>
                <?php endif ?>
            </div>

            <div class="card">
                <h2>Aksi Cepat</h2>
                <div class="flex" style="flex-wrap: wrap;">
                    <a href="?page=pengiriman&action=create" class="btn btn-primary" style="padding: 12px 20px;">+ Catat Pengiriman Baru</a>
                    <a href="?page=bahan&action=create" class="btn btn-secondary" style="padding: 12px 20px;">+ Tambah Stok Bahan</a>
                    <a href="?page=laporan" class="btn btn-secondary" style="padding: 12px 20px;">Lihat Laporan Harian</a>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Info & Alert -->
        <div>
            <div class="card" style="border-top: 4px solid var(--err);">
                <h2>Peringatan Stok Rendah</h2>
                <?php if (!$stok_rendah): ?>
                    <p style="color: var(--acc); font-weight: 600;">✅ Semua stok dalam kondisi aman.</p>
                <?php else: ?>
                    <?php foreach ($stok_rendah as $b): ?>
                    <div style="padding: 10px 0; border-bottom: 1px solid var(--line);">
                        <div class="flex justify-between">
                            <span style="font-weight: 600;"><?= e($b['nama_bahan']) ?></span>
                            <span style="color: var(--err); font-weight: 700;"><?= e($b['stok']) ?> <?= e($b['satuan']) ?></span>
                        </div>
                        <div style="height: 6px; background: #eee; border-radius: 3px; margin-top: 6px;">
                            <div style="height: 100%; width: <?= min(100, ((float)$b['stok']/20)*100) ?>%; background: var(--err); border-radius: 3px;"></div>
                        </div>
                    </div>
                    <?php endforeach ?>
                    <div class="mt-2"><a href="?page=stok" class="btn btn-secondary btn-sm" style="width: 100%; text-align: center;">Kelola Semua Stok</a></div>
                <?php endif ?>
            </div>

            <div class="card">
                <h2>Informasi Sistem</h2>
                <div class="text-muted" style="font-size: 0.85rem;">
                    <p>🏢 <strong>SPPG Aktif:</strong> <?= $stats['dapur'] ?> unit</p>
                    <p>📦 <strong>Total Bahan:</strong> <?= $stats['bahan'] ?> jenis</p>
                    <p>📅 <strong>Update Terakhir:</strong> <?= date('H:i:s') ?></p>
                </div>
            </div>
        </div>
    </div>
    <?php
}

function render_sekolah_index(PDO $pdo): void {
    $fj = $_GET['jenjang'] ?? '';
    $sql = "SELECT s.*, (SELECT COUNT(*) FROM siswa WHERE id_sekolah=s.id_sekolah) AS jml FROM sekolah s";
    $p = [];
    if ($fj) { $sql .= " WHERE s.jenjang=?"; $p[] = $fj; }
    $sql .= " ORDER BY s.nama_sekolah";
    $st = $pdo->prepare($sql); $st->execute($p);
    $rows = $st->fetchAll();
    ?>
    <div class="flex justify-between mb-2"><h1>Daftar Sekolah</h1>
        <a href="?page=sekolah&action=create" class="btn btn-primary">+ Tambah</a></div>
    <form method="get" class="card mb-2">
        <input type="hidden" name="page" value="sekolah">
        <label>Filter Jenjang</label>
        <select name="jenjang" onchange="this.form.submit()">
            <option value="">Semua</option>
            <?php foreach (['SD','SMP','SMA'] as $j): ?>
                <option <?= $fj===$j?'selected':'' ?>><?= $j ?></option>
            <?php endforeach ?>
        </select>
    </form>
    <div class="card"><?php if (!$rows): ?><p class="text-muted">Belum ada sekolah.</p>
    <?php else: ?><table class="stack">
        <tr><th>Nama</th><th>Jenjang</th><th>Alamat</th><th>Siswa</th><th>Aksi</th></tr>
        <?php foreach ($rows as $r): ?><tr>
            <td data-label="Nama"><strong><?= e($r['nama_sekolah']) ?></strong></td>
            <td data-label="Jenjang"><?= e($r['jenjang']) ?></td><td data-label="Alamat"><?= e($r['alamat']) ?></td><td data-label="Siswa"><?= (int)$r['jml'] ?></td>
            <td data-label="Aksi">
                <a class="btn btn-secondary btn-sm" href="?page=sekolah&action=edit&id=<?= $r['id_sekolah'] ?>">Edit</a>
                <form method="post" action="?page=sekolah&action=sekolah_destroy" style="display:inline" onsubmit="return confirm('Hapus sekolah?')">
                    <?= csrf_field() ?><input type="hidden" name="id_sekolah" value="<?= $r['id_sekolah'] ?>">
                    <button class="btn btn-danger btn-sm">Hapus</button>
                </form>
            </td>
        </tr><?php endforeach ?></table><?php endif ?>
    </div>
    <?php
}

function render_sekolah_form(PDO $pdo): void {
    $editing = in_array($_GET['action'] ?? '', ['edit','show'], true);
    $row = ['id_sekolah'=>'','nama_sekolah'=>'','alamat'=>'','jenjang'=>'SD'];
    if ($editing && !empty($_GET['id'])) {
        $st = $pdo->prepare("SELECT * FROM sekolah WHERE id_sekolah=?");
        $st->execute([(int)$_GET['id']]);
        $row = $st->fetch() ?: $row;
    }
    $siswa = [];
    if ($editing && !empty($row['id_sekolah'])) {
        $st = $pdo->prepare("SELECT * FROM siswa WHERE id_sekolah=? ORDER BY kelas, nama_siswa");
        $st->execute([(int)$row['id_sekolah']]);
        $siswa = $st->fetchAll();
    }
    ?>
    <h1><?= $editing ? 'Edit' : 'Tambah' ?> Sekolah</h1>
    <form method="post" class="card" action="?page=sekolah&action=<?= $editing?'sekolah_update':'sekolah_store' ?>">
        <?= csrf_field() ?>
        <?php if ($editing): ?><input type="hidden" name="id_sekolah" value="<?= $row['id_sekolah'] ?>"><?php endif ?>
        <div class="form-group"><label>Nama Sekolah</label>
            <input name="nama_sekolah" required maxlength="100" value="<?= e($row['nama_sekolah']) ?>"></div>
        <div class="form-group"><label>Alamat</label>
            <input name="alamat" required maxlength="255" value="<?= e($row['alamat']) ?>"></div>
        <div class="form-group"><label>Jenjang</label>
            <select name="jenjang"><?php foreach (['SD','SMP','SMA'] as $j): ?>
                <option <?= $row['jenjang']===$j?'selected':'' ?>><?= $j ?></option>
            <?php endforeach ?></select></div>
        <button class="btn btn-primary">Simpan</button>
        <a href="?page=sekolah" class="btn btn-secondary">Batal</a>
    </form>
    <?php if ($editing && !empty($row['id_sekolah'])): ?>
    <div class="card">
        <div class="flex justify-between mb-2"><h2>Daftar Siswa</h2>
            <a class="btn btn-primary btn-sm" href="?page=siswa&action=create&id_sekolah=<?= (int)$row['id_sekolah'] ?>">+ Tambah Siswa</a></div>
        <?php if (!$siswa): ?><p class="text-muted">Belum ada siswa.</p>
        <?php else:
            $kelasGroups = [];
            foreach ($siswa as $sw) $kelasGroups[$sw['kelas']][] = $sw;
            foreach ($kelasGroups as $kelas => $classRows): ?>
                <div class="class-group school-detail-class">
                    <div class="class-heading"><strong>Kelas <?= e($kelas) ?></strong><span><?= count($classRows) ?> siswa</span></div>
                    <div class="student-list">
                    <?php foreach ($classRows as $sw): ?><div class="student-row">
                        <a href="?page=siswa&action=show&id_sekolah=<?= (int)$row['id_sekolah'] ?>&id_siswa=<?= $sw['id_siswa'] ?>"><strong><?= e($sw['nama_siswa']) ?></strong><small>ID <?= (int)$sw['id_siswa'] ?></small></a>
                        <a class="btn btn-secondary btn-sm" href="?page=siswa&action=edit&id_sekolah=<?= (int)$row['id_sekolah'] ?>&id_siswa=<?= $sw['id_siswa'] ?>">Edit</a>
                    </div><?php endforeach ?>
                    </div>
                </div>
            <?php endforeach; endif ?>
    </div>
    <?php endif ?>
    <?php
}

function render_sekolah_show(PDO $pdo): void {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM sekolah WHERE id_sekolah=?");
    $st->execute([$id]);
    $s = $st->fetch() ?: die('Sekolah tidak ditemukan.');
    $st = $pdo->prepare("SELECT * FROM siswa WHERE id_sekolah=? ORDER BY kelas, nama_siswa");
    $st->execute([$id]);
    $siswa = $st->fetchAll();
    ?>
    <h1><?= e($s['nama_sekolah']) ?></h1>
    <p class="text-muted"><?= e($s['jenjang']) ?> &middot; <?= e($s['alamat']) ?></p>
    <p>
        <a class="btn btn-secondary btn-sm" href="?page=sekolah&action=edit&id=<?= $id ?>">Edit</a>
        <a class="btn btn-primary btn-sm" href="?page=siswa&action=create&id_sekolah=<?= $id ?>">+ Tambah Siswa</a>
    </p>
    <div class="card">
        <h2>Daftar Siswa</h2>
        <?php if (!$siswa): ?><p class="text-muted">Belum ada siswa.</p>
        <?php else:
            $kelasGroups = [];
            foreach ($siswa as $sw) $kelasGroups[$sw['kelas']][] = $sw;
            foreach ($kelasGroups as $kelas => $classRows): ?>
                <div class="class-group school-detail-class">
                    <div class="class-heading"><strong>Kelas <?= e($kelas) ?></strong><span><?= count($classRows) ?> siswa</span></div>
                    <div class="student-list">
                    <?php foreach ($classRows as $sw): ?><div class="student-row">
                        <a href="?page=siswa&action=show&id_sekolah=<?= $id ?>&id_siswa=<?= $sw['id_siswa'] ?>"><strong><?= e($sw['nama_siswa']) ?></strong><small>ID <?= (int)$sw['id_siswa'] ?></small></a>
                        <a class="btn btn-secondary btn-sm" href="?page=siswa&action=edit&id_sekolah=<?= $id ?>&id_siswa=<?= $sw['id_siswa'] ?>">Edit</a>
                    </div><?php endforeach ?>
                    </div>
                </div>
            <?php endforeach; endif ?>
    </div>
    <?php
}

function render_siswa_index(PDO $pdo): void {
    $fs = (int)($_GET['id_sekolah'] ?? 0);
    $q  = trim($_GET['q'] ?? '');

    // ------------------------------------------------------------
    // Query: join langsung, TIDAK lewat view (lebih tahan banting)
    // ------------------------------------------------------------
    $sql = "SELECT sw.id_sekolah, sw.id_siswa, sw.nama_siswa, sw.kelas,
                   sk.nama_sekolah, sk.jenjang
            FROM siswa sw
            LEFT JOIN sekolah sk ON sk.id_sekolah = sw.id_sekolah
            WHERE 1=1";
    $p = [];
    if ($fs) { $sql .= " AND sw.id_sekolah = ?"; $p[] = $fs; }
    if ($q)  { $sql .= " AND (sw.nama_siswa LIKE ? OR sw.kelas LIKE ?)";
               $p[] = "%$q%"; $p[] = "%$q%"; }
    $sql .= " ORDER BY sk.nama_sekolah, sw.kelas, sw.nama_siswa";

    try {
        $st = $pdo->prepare($sql);
        $st->execute($p);
        $rows = $st->fetchAll();
    } catch (PDOException $e) {
        // Tampilkan error di layar supaya kelihatan penyebabnya
        error_log('siswa_index: ' . $e->getMessage());
        echo '<div class="alert alert-error">'
           . '<strong>Gagal memuat data siswa.</strong><br>'
           . htmlspecialchars($e->getMessage())
           . '</div>';
        return;
    }

    // Dropdown filter sekolah (dibungkus try juga, untuk amannya)
    try {
        $sekolah = $pdo->query(
            "SELECT id_sekolah, nama_sekolah FROM sekolah ORDER BY nama_sekolah"
        )->fetchAll();
    } catch (PDOException $e) {
        $sekolah = [];
    }

    // ------------------------------------------------------------
    // Grouping per sekolah -> per kelas
    // ------------------------------------------------------------
    $groups = [];
    foreach ($rows as $r) {
        $sid = (int)$r['id_sekolah'];
        if (!isset($groups[$sid])) {
            $groups[$sid] = [
                'nama' => $r['nama_sekolah'] ?? '(sekolah tidak ditemukan)',
                'rows' => [],
            ];
        }
        $groups[$sid]['rows'][$r['kelas']][] = $r;
    }

    $expanded = (int)($_GET['expand'] ?? 0);
    $keep = static function (int $id, bool $open = false) use ($q, $fs): string {
        return '?page=siswa&q=' . rawurlencode($q)
             . '&id_sekolah=' . $fs
             . '&expand=' . ($open ? $id : 0);
    };
    ?>
    <div class="flex justify-between mb-2">
        <h1>Daftar Siswa <span class="count-pill"><?= count($rows) ?></span></h1>
        <a href="?page=siswa&action=create" class="btn btn-primary">+ Tambah</a>
    </div>

    <form method="get" class="card mb-2 flex filter-bar">
        <input type="hidden" name="page" value="siswa">
        <div class="form-group" style="flex:1;margin:0">
            <label>Cari nama / kelas</label>
            <input name="q" value="<?= e($q) ?>" placeholder="Contoh: Andi atau 7A">
        </div>
        <div class="form-group" style="flex:1;margin:0">
            <label>Sekolah</label>
            <select name="id_sekolah">
                <option value="">Semua sekolah</option>
                <?php foreach ($sekolah as $s): ?>
                    <option value="<?= (int)$s['id_sekolah'] ?>"
                        <?= $fs == $s['id_sekolah'] ? 'selected' : '' ?>>
                        <?= e($s['nama_sekolah']) ?>
                    </option>
                <?php endforeach ?>
            </select>
        </div>
        <button class="btn btn-secondary" style="align-self:flex-end">Terapkan Filter</button>
    </form>

    <?php if (!$groups): ?>
        <div class="card empty-state">
            <h2>Siswa tidak ditemukan</h2>
            <p class="text-muted">
                <?php if ($q !== '' || $fs): ?>
                    Tidak ada siswa yang cocok dengan filter. Coba ubah kata kunci atau pilih sekolah lain.
                <?php else: ?>
                    Belum ada data siswa. Klik <strong>+ Tambah</strong> untuk menambahkan siswa pertama.
                <?php endif ?>
            </p>
        </div>
    <?php else: foreach ($groups as $schoolId => $school):
        $allSchoolRows = array_merge(...array_values($school['rows']));
        $isExpanded    = $expanded === (int)$schoolId;
        $previewRows   = array_slice($allSchoolRows, 0, 3);
        ?>
        <section class="school-group card">
            <div class="school-heading">
                <div>
                    <h2><?= e($school['nama']) ?></h2>
                    <span class="text-muted"><?= count($allSchoolRows) ?> siswa</span>
                </div>
                <?php if ($isExpanded): ?>
                    <a class="btn btn-secondary btn-sm" href="<?= e($keep($schoolId)) ?>">Sembunyikan</a>
                <?php else: ?>
                    <a class="btn btn-primary btn-sm" href="<?= e($keep($schoolId, true)) ?>">Lihat Semua Siswa</a>
                <?php endif ?>
            </div>

            <?php if (!$isExpanded): ?>
                <div class="student-preview">
                    <span class="text-muted">Preview siswa:</span>
                    <?php foreach ($previewRows as $r): ?>
                        <span class="preview-name"><?= e($r['nama_siswa']) ?></span>
                    <?php endforeach ?>
                    <?php if (count($allSchoolRows) > count($previewRows)): ?>
                        <span class="text-muted">+ <?= count($allSchoolRows) - count($previewRows) ?> siswa lainnya</span>
                    <?php endif ?>
                </div>
            <?php else: ?>
                <div class="class-grid">
                <?php foreach ($school['rows'] as $kelas => $classRows): ?>
                    <div class="class-group">
                        <div class="class-heading">
                            <strong>Kelas <?= e($kelas) ?></strong>
                            <span><?= count($classRows) ?> siswa</span>
                        </div>
                        <div class="student-list">
                        <?php foreach ($classRows as $r): ?>
                            <div class="student-row">
                                <a href="?page=siswa&action=show&id_sekolah=<?= (int)$r['id_sekolah'] ?>&id_siswa=<?= (int)$r['id_siswa'] ?>">
                                    <strong><?= e($r['nama_siswa']) ?></strong>
                                    <small>ID <?= (int)$r['id_siswa'] ?></small>
                                </a>
                                <span>
                                    <a class="btn btn-secondary btn-sm"
                                       href="?page=siswa&action=edit&id_sekolah=<?= (int)$r['id_sekolah'] ?>&id_siswa=<?= (int)$r['id_siswa'] ?>">
                                        Edit
                                    </a>
                                </span>
                            </div>
                        <?php endforeach ?>
                        </div>
                    </div>
                <?php endforeach ?>
                </div>
            <?php endif ?>
        </section>
    <?php endforeach; endif ?>
    <?php
}

function render_siswa_form(PDO $pdo): void {
    $editing = ($_GET['action'] ?? '') === 'edit';
    $row = ['id_sekolah'=>(int)($_GET['id_sekolah'] ?? 0),'id_siswa'=>'','nama_siswa'=>'','kelas'=>''];
    if ($editing) {
        $st = $pdo->prepare("SELECT * FROM siswa WHERE id_sekolah=? AND id_siswa=?");
        $st->execute([(int)$_GET['id_sekolah'], (int)$_GET['id_siswa']]);
        $row = $st->fetch() ?: $row;
    } else {
        // Saran ID berikutnya untuk sekolah terpilih
        if ($row['id_sekolah']) {
            $st = $pdo->prepare("SELECT COALESCE(MAX(id_siswa),0)+1 AS nxt FROM siswa WHERE id_sekolah=?");
            $st->execute([$row['id_sekolah']]);
            $row['id_siswa'] = $st->fetch()['nxt'];
        }
    }
    $sekolah = $pdo->query("SELECT * FROM sekolah ORDER BY nama_sekolah")->fetchAll();
    ?>
    <h1><?= $editing ? 'Edit' : 'Tambah' ?> Siswa</h1>
    <form method="post" class="card" action="?page=siswa&action=<?= $editing?'siswa_update':'siswa_store' ?>">
        <?= csrf_field() ?>
        <div class="form-group"><label>Sekolah</label>
            <select name="id_sekolah" required <?= $editing?'disabled':'' ?>>
                <option value="">-- Pilih --</option>
                <?php foreach ($sekolah as $s): ?>
                    <option value="<?= $s['id_sekolah'] ?>" <?= $row['id_sekolah']==$s['id_sekolah']?'selected':'' ?>><?= e($s['nama_sekolah']) ?></option>
                <?php endforeach ?>
            </select>
            <?php if ($editing): ?>
                <input type="hidden" name="id_sekolah" value="<?= $row['id_sekolah'] ?>">
                <small class="text-muted">Sekolah tidak bisa diubah setelah dibuat.</small>
            <?php endif ?>
        </div>
        <div class="form-group"><label>ID Siswa</label>
            <input type="number" name="id_siswa" required min="1" value="<?= e($row['id_siswa']) ?>" <?= $editing?'readonly':'' ?>></div>
        <div class="form-group"><label>Nama</label>
            <input name="nama_siswa" required maxlength="100" value="<?= e($row['nama_siswa']) ?>"></div>
        <div class="form-group"><label>Kelas</label>
            <input name="kelas" required maxlength="10" value="<?= e($row['kelas']) ?>"></div>
        <button class="btn btn-primary">Simpan</button>
        <a href="?page=siswa" class="btn btn-secondary">Batal</a>
    </form>
    <?php
}

function render_siswa_show(PDO $pdo): void {
    $id_s = (int)($_GET['id_sekolah'] ?? 0);
    $id_w = (int)($_GET['id_siswa'] ?? 0);
    $st = $pdo->prepare("SELECT s.*, sk.nama_sekolah FROM siswa s JOIN sekolah sk ON sk.id_sekolah=s.id_sekolah WHERE s.id_sekolah=? AND s.id_siswa=?");
    $st->execute([$id_s, $id_w]);
    $sw = $st->fetch() ?: die('Siswa tidak ditemukan.');
    $st = $pdo->prepare("SELECT a.id_bahan, b.nama_bahan, a.keterangan FROM alergi_siswa a JOIN bahan_baku b ON b.id_bahan=a.id_bahan WHERE a.id_sekolah=? AND a.id_siswa=?");
    $st->execute([$id_s, $id_w]);
    $alergi = $st->fetchAll();
    $bahan = $pdo->query("SELECT id_bahan, nama_bahan FROM bahan_baku ORDER BY nama_bahan")->fetchAll();
    ?>
    <h1><?= e($sw['nama_siswa']) ?></h1>
    <p class="text-muted"><?= e($sw['nama_sekolah']) ?> &middot; Kelas <?= e($sw['kelas']) ?> &middot; ID <?= $id_w ?></p>
    <p>
        <a class="btn btn-secondary btn-sm" href="?page=siswa&action=edit&id_sekolah=<?= $id_s ?>&id_siswa=<?= $id_w ?>">Edit Siswa</a>
        <a class="btn btn-secondary btn-sm" href="?page=sekolah&action=show&id=<?= $id_s ?>">Kembali ke Sekolah</a>
    </p>
    <div class="card"><h2>Alergi Bahan (<?= count($alergi) ?>)</h2>
        <?php if (!$alergi): ?><p class="text-muted">Tidak ada alergi tercatat.</p>
        <?php else: ?><table><tr><th>Bahan</th><th>Keterangan</th><th></th></tr>
            <?php foreach ($alergi as $a): ?><tr>
                <td><?= e($a['nama_bahan']) ?></td><td><?= e($a['keterangan'] ?: '-') ?></td>
                <td><form method="post" action="?page=siswa&action=alergi_destroy" onsubmit="return confirm('Hapus alergi ini?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id_sekolah" value="<?= $id_s ?>">
                    <input type="hidden" name="id_siswa" value="<?= $id_w ?>">
                    <input type="hidden" name="id_bahan" value="<?= $a['id_bahan'] ?>">
                    <button class="btn btn-danger btn-sm">Hapus</button>
                </form></td>
            </tr><?php endforeach ?>
        </table><?php endif ?>
        <h3 class="mt-2">Tambah Alergi</h3>
        <form method="post" action="?page=siswa&action=alergi_store" class="flex">
            <?= csrf_field() ?>
            <input type="hidden" name="id_sekolah" value="<?= $id_s ?>">
            <input type="hidden" name="id_siswa" value="<?= $id_w ?>">
            <select name="id_bahan" required style="flex:1">
                <option value="">-- Pilih bahan --</option>
                <?php foreach ($bahan as $b): ?><option value="<?= $b['id_bahan'] ?>"><?= e($b['nama_bahan']) ?></option><?php endforeach ?>
            </select>
            <input name="keterangan" placeholder="Keterangan (opsional)" style="flex:2">
            <button class="btn btn-primary">Tambah</button>
        </form>
    </div>
    <?php
}

function render_bahan_index(PDO $pdo): void {
    $rows = $pdo->query("SELECT * FROM bahan_baku ORDER BY nama_bahan")->fetchAll();
    ?>
    <div class="flex justify-between mb-2"><h1>Bahan Baku</h1>
        <a href="?page=bahan&action=create" class="btn btn-primary">+ Tambah</a></div>
    <div class="card"><table class="stack">
        <tr><th>Nama</th><th>Satuan</th><th>Stok</th><th>Aksi</th></tr>
        <?php foreach ($rows as $r): ?><tr>
            <td data-label="Nama"><strong><?= e($r['nama_bahan']) ?></strong></td>
            <td data-label="Satuan"><?= e($r['satuan']) ?></td><td data-label="Stok"><?= e($r['stok']) ?></td>
            <td data-label="Aksi">
                <a class="btn btn-secondary btn-sm" href="?page=bahan&action=edit&id=<?= $r['id_bahan'] ?>">Edit</a>
                <form method="post" action="?page=bahan&action=bahan_destroy" style="display:inline" onsubmit="return confirm('Hapus bahan?')">
                    <?= csrf_field() ?><input type="hidden" name="id_bahan" value="<?= $r['id_bahan'] ?>">
                    <button class="btn btn-danger btn-sm">Hapus</button>
                </form>
            </td>
        </tr><?php endforeach ?>
    </table></div>
    <?php
}

function render_bahan_form(PDO $pdo): void {
    $editing = in_array($_GET['action'] ?? '', ['edit','show'], true);
    $row = ['id_bahan'=>'','nama_bahan'=>'','satuan'=>'kg'];
    if ($editing) {
        $st = $pdo->prepare("SELECT * FROM bahan_baku WHERE id_bahan=?");
        $st->execute([(int)$_GET['id']]);
        $row = $st->fetch() ?: $row;
    }
    $riwayat = [];
    if ($editing && !empty($row['id_bahan'])) {
        $st = $pdo->prepare("SELECT * FROM stok_transaksi WHERE id_bahan=? ORDER BY tanggal DESC, id_transaksi DESC LIMIT 50");
        $st->execute([(int)$row['id_bahan']]);
        $riwayat = $st->fetchAll();
    }
    ?>
    <h1><?= $editing ? 'Edit' : 'Tambah' ?> Bahan</h1>
    <form method="post" class="card" action="?page=bahan&action=<?= $editing?'bahan_update':'bahan_store' ?>">
        <?= csrf_field() ?>
        <?php if ($editing): ?><input type="hidden" name="id_bahan" value="<?= $row['id_bahan'] ?>"><?php endif ?>
        <div class="form-group"><label>Nama</label><input name="nama_bahan" required maxlength="100" value="<?= e($row['nama_bahan']) ?>"></div>
        <div class="form-group"><label>Satuan</label>
            <select name="satuan"><?php foreach (['kg','liter','pcs'] as $u): ?>
                <option <?= $row['satuan']===$u?'selected':'' ?>><?= $u ?></option>
            <?php endforeach ?></select></div>
        <button class="btn btn-primary">Simpan</button>
        <a href="?page=bahan" class="btn btn-secondary">Batal</a>
    </form>
    <?php if ($editing && !empty($row['id_bahan'])): ?>
    <div class="card">
        <p class="text-muted">Stok saat ini: <strong><?= e($row['stok']) ?> <?= e($row['satuan']) ?></strong></p>
        <h2>Catat Transaksi Stok</h2>
        <form method="post" action="?page=bahan&action=bahan_stok" class="flex" style="flex-wrap:wrap;gap:8px">
            <?= csrf_field() ?>
            <input type="hidden" name="id_bahan" value="<?= (int)$row['id_bahan'] ?>">
            <select name="tipe" required style="flex:1">
                <option value="masuk">Masuk (+)</option>
                <option value="keluar">Keluar (-)</option>
                <option value="koreksi">Koreksi (=)</option>
            </select>
            <input type="number" step="0.01" min="0.01" name="jumlah" required placeholder="Jumlah" style="flex:1">
            <input type="date" name="tanggal" value="<?= date('Y-m-d') ?>" style="flex:1">
            <input name="referensi" placeholder="Referensi" style="flex:1">
            <input name="keterangan" placeholder="Keterangan" style="flex:2">
            <button class="btn btn-primary">Simpan</button>
        </form>
    </div>
    <div class="card">
        <h2>Riwayat Transaksi (50 terbaru)</h2>
        <?php if (!$riwayat): ?><p class="text-muted">Belum ada transaksi.</p>
        <?php else: ?><table><tr><th>Tanggal</th><th>Tipe</th><th>Jumlah</th><th>Referensi</th><th>Keterangan</th></tr>
            <?php foreach ($riwayat as $r): ?><tr>
                <td><?= e($r['tanggal']) ?></td><td><?= e($r['tipe']) ?></td><td><?= e($r['jumlah']) ?></td>
                <td><?= e($r['referensi'] ?: '-') ?></td><td><?= e($r['keterangan'] ?: '-') ?></td>
            </tr><?php endforeach ?>
        </table><?php endif ?>
    </div>
    <?php endif ?>
    <?php
}

function render_bahan_show(PDO $pdo): void {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM bahan_baku WHERE id_bahan=?");
    $st->execute([$id]);
    $b = $st->fetch() ?: die('Bahan tidak ditemukan.');
    $st = $pdo->prepare("SELECT * FROM stok_transaksi WHERE id_bahan=? ORDER BY tanggal DESC, id_transaksi DESC LIMIT 50");
    $st->execute([$id]);
    $riwayat = $st->fetchAll();
    ?>
    <h1><?= e($b['nama_bahan']) ?></h1>
    <p class="text-muted">Stok saat ini: <strong><?= e($b['stok']) ?> <?= e($b['satuan']) ?></strong></p>
    <div class="card"><h2>Catat Transaksi Stok</h2>
        <form method="post" action="?page=bahan&action=bahan_stok" class="flex" style="flex-wrap:wrap;gap:8px">
            <?= csrf_field() ?>
            <input type="hidden" name="id_bahan" value="<?= $id ?>">
            <select name="tipe" required style="flex:1">
                <option value="masuk">Masuk (+)</option>
                <option value="keluar">Keluar (−)</option>
                <option value="koreksi">Koreksi (=)</option>
            </select>
            <input type="number" step="0.01" min="0.01" name="jumlah" required placeholder="Jumlah" style="flex:1">
            <input type="date" name="tanggal" value="<?= date('Y-m-d') ?>" style="flex:1">
            <input name="referensi" placeholder="Referensi" style="flex:1">
            <input name="keterangan" placeholder="Keterangan" style="flex:2">
            <button class="btn btn-primary">Simpan</button>
        </form>
    </div>
    <div class="card"><h2>Riwayat Transaksi (50 terbaru)</h2>
        <?php if (!$riwayat): ?><p class="text-muted">Belum ada transaksi.</p>
        <?php else: ?><table><tr><th>Tanggal</th><th>Tipe</th><th>Jumlah</th><th>Referensi</th><th>Keterangan</th></tr>
            <?php foreach ($riwayat as $r): ?><tr>
                <td><?= e($r['tanggal']) ?></td><td><?= e($r['tipe']) ?></td><td><?= e($r['jumlah']) ?></td>
                <td><?= e($r['referensi'] ?: '-') ?></td><td><?= e($r['keterangan'] ?: '-') ?></td>
            </tr><?php endforeach ?>
        </table><?php endif ?>
    </div>
    <?php
}

function render_menu_index(PDO $pdo): void {
    $rows = $pdo->query("SELECT * FROM paket_menu ORDER BY nama_menu")->fetchAll();
    ?>
    <div class="flex justify-between mb-2"><h1>Paket Menu</h1>
        <a href="?page=menu&action=create" class="btn btn-primary">+ Tambah</a></div>
    <div class="card"><table class="stack"><tr><th>Nama</th><th>Kalori</th><th>Aksi</th></tr>
        <?php foreach ($rows as $r): ?><tr>
            <td data-label="Nama"><strong><?= e($r['nama_menu']) ?></strong></td>
            <td data-label="Kalori"><?= e($r['kalori'] ?: '-') ?></td>
            <td data-label="Aksi">
                <a class="btn btn-secondary btn-sm" href="?page=menu&action=edit&id=<?= $r['id_menu'] ?>">Edit</a>
                <form method="post" action="?page=menu&action=menu_destroy" style="display:inline" onsubmit="return confirm('Hapus menu?')">
                    <?= csrf_field() ?><input type="hidden" name="id_menu" value="<?= $r['id_menu'] ?>">
                    <button class="btn btn-danger btn-sm">Hapus</button>
                </form>
            </td>
        </tr><?php endforeach ?>
    </table></div>
    <?php
}

function render_menu_form(PDO $pdo): void {
    $editing = in_array($_GET['action'] ?? '', ['edit','show'], true);
    $row = ['id_menu'=>'','nama_menu'=>'','kalori'=>'','deskripsi'=>''];
    if ($editing) {
        $st = $pdo->prepare("SELECT * FROM paket_menu WHERE id_menu=?");
        $st->execute([(int)$_GET['id']]);
        $row = $st->fetch() ?: $row;
    }
    $resep = [];
    $bahan = [];
    if ($editing && !empty($row['id_menu'])) {
        $id = (int)$row['id_menu'];
        $st = $pdo->prepare("SELECT d.id_bahan, b.nama_bahan, d.jumlah_per_porsi, b.satuan FROM detail_menu_bahan d JOIN bahan_baku b ON b.id_bahan=d.id_bahan WHERE d.id_menu=? ORDER BY b.nama_bahan");
        $st->execute([$id]);
        $resep = $st->fetchAll();
        $bahan = $pdo->query("SELECT id_bahan, nama_bahan FROM bahan_baku WHERE id_bahan NOT IN (SELECT id_bahan FROM detail_menu_bahan WHERE id_menu=" . $id . ") ORDER BY nama_bahan")->fetchAll();
    }
    ?>
    <h1><?= $editing ? 'Edit' : 'Tambah' ?> Menu</h1>
    <form method="post" class="card" action="?page=menu&action=<?= $editing?'menu_update':'menu_store' ?>">
        <?= csrf_field() ?>
        <?php if ($editing): ?><input type="hidden" name="id_menu" value="<?= $row['id_menu'] ?>"><?php endif ?>
        <div class="form-group"><label>Nama Menu</label><input name="nama_menu" required maxlength="100" value="<?= e($row['nama_menu']) ?>"></div>
        <div class="form-group"><label>Kalori (opsional)</label><input type="number" name="kalori" min="1" value="<?= e($row['kalori']) ?>"></div>
        <div class="form-group"><label>Deskripsi</label><textarea name="deskripsi" rows="3"><?= e($row['deskripsi']) ?></textarea></div>
        <button class="btn btn-primary">Simpan</button>
        <a href="?page=menu" class="btn btn-secondary">Batal</a>
    </form>
    <?php if ($editing && !empty($row['id_menu'])):
        $id = (int)$row['id_menu']; ?>
    <div class="card">
        <h2>Resep / Komposisi per Porsi</h2>
        <?php if (!$resep): ?><p class="text-muted">Belum ada bahan.</p>
        <?php else: ?><table><tr><th>Bahan</th><th>Jumlah per porsi</th><th>Satuan</th><th></th></tr>
            <?php foreach ($resep as $r): ?><tr>
                <td><?= e($r['nama_bahan']) ?></td><td><?= e($r['jumlah_per_porsi']) ?></td><td><?= e($r['satuan']) ?></td>
                <td><form method="post" action="?page=menu&action=menu_resep_destroy" onsubmit="return confirm('Hapus bahan?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id_menu" value="<?= $id ?>">
                    <input type="hidden" name="id_bahan" value="<?= $r['id_bahan'] ?>">
                    <button class="btn btn-danger btn-sm">Hapus</button>
                </form></td>
            </tr><?php endforeach ?>
        </table><?php endif ?>
        <h3 class="mt-2">Tambah Bahan</h3>
        <?php if (!$bahan): ?><p class="text-muted">Semua bahan sudah masuk resep.</p>
        <?php else: ?><form method="post" action="?page=menu&action=menu_resep_store" class="flex">
            <?= csrf_field() ?>
            <input type="hidden" name="id_menu" value="<?= $id ?>">
            <select name="id_bahan" required style="flex:1">
                <option value="">-- Pilih bahan --</option>
                <?php foreach ($bahan as $b): ?><option value="<?= $b['id_bahan'] ?>"><?= e($b['nama_bahan']) ?></option><?php endforeach ?>
            </select>
            <input type="number" step="0.001" min="0.001" name="jumlah_per_porsi" required placeholder="Jumlah per porsi" style="flex:1">
            <button class="btn btn-primary">Tambah</button>
        </form><?php endif ?>
    </div>
    <?php endif ?>
    <?php
}

function render_menu_show(PDO $pdo): void {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM paket_menu WHERE id_menu=?");
    $st->execute([$id]);
    $m = $st->fetch() ?: die('Menu tidak ditemukan.');
    $st = $pdo->prepare("SELECT d.id_bahan, b.nama_bahan, d.jumlah_per_porsi, b.satuan FROM detail_menu_bahan d JOIN bahan_baku b ON b.id_bahan=d.id_bahan WHERE d.id_menu=? ORDER BY b.nama_bahan");
    $st->execute([$id]);
    $resep = $st->fetchAll();
    $bahan = $pdo->query("SELECT id_bahan, nama_bahan FROM bahan_baku WHERE id_bahan NOT IN (SELECT id_bahan FROM detail_menu_bahan WHERE id_menu=" . $id . ") ORDER BY nama_bahan")->fetchAll();
    ?>
    <h1><?= e($m['nama_menu']) ?></h1>
    <p class="text-muted"><?= e($m['kalori'] ? $m['kalori'].' kkal' : '-') ?> &middot; <?= e($m['deskripsi'] ?: '-') ?></p>
    <p><a class="btn btn-secondary btn-sm" href="?page=menu&action=edit&id=<?= $id ?>">Edit Menu</a></p>
    <div class="card"><h2>Resep / Komposisi per Porsi</h2>
        <?php if (!$resep): ?><p class="text-muted">Belum ada bahan.</p>
        <?php else: ?><table><tr><th>Bahan</th><th>Jumlah per porsi</th><th>Satuan</th><th></th></tr>
            <?php foreach ($resep as $r): ?><tr>
                <td><?= e($r['nama_bahan']) ?></td><td><?= e($r['jumlah_per_porsi']) ?></td><td><?= e($r['satuan']) ?></td>
                <td><form method="post" action="?page=menu&action=menu_resep_destroy" onsubmit="return confirm('Hapus bahan?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id_menu" value="<?= $id ?>">
                    <input type="hidden" name="id_bahan" value="<?= $r['id_bahan'] ?>">
                    <button class="btn btn-danger btn-sm">Hapus</button>
                </form></td>
            </tr><?php endforeach ?>
        </table><?php endif ?>
        <h3 class="mt-2">Tambah Bahan</h3>
        <?php if (!$bahan): ?><p class="text-muted">Semua bahan sudah masuk resep.</p>
        <?php else: ?><form method="post" action="?page=menu&action=menu_resep_store" class="flex">
            <?= csrf_field() ?>
            <input type="hidden" name="id_menu" value="<?= $id ?>">
            <select name="id_bahan" required style="flex:1">
                <option value="">-- Pilih bahan --</option>
                <?php foreach ($bahan as $b): ?><option value="<?= $b['id_bahan'] ?>"><?= e($b['nama_bahan']) ?></option><?php endforeach ?>
            </select>
            <input type="number" step="0.001" min="0.001" name="jumlah_per_porsi" required placeholder="Jumlah per porsi" style="flex:1">
            <button class="btn btn-primary">Tambah</button>
        </form><?php endif ?>
    </div>
    <?php
}

function render_dapur_index(PDO $pdo): void {
    $rows = $pdo->query("SELECT * FROM dapur_umum ORDER BY nama_dapur")->fetchAll();
    ?>
    <div class="flex justify-between mb-2"><h1>SPPG / Dapur</h1>
        <a href="?page=dapur&action=create" class="btn btn-primary">+ Tambah</a></div>
    <div class="card"><table class="stack"><tr><th>Nama</th><th>Alamat</th><th>Kapasitas</th><th>Aksi</th></tr>
        <?php foreach ($rows as $r): ?><tr>
            <td data-label="Nama"><?= e($r['nama_dapur']) ?></td><td data-label="Alamat"><?= e($r['alamat']) ?></td><td data-label="Kapasitas"><?= (int)$r['kapasitas_porsi'] ?> porsi</td>
            <td data-label="Aksi">
                <a class="btn btn-secondary btn-sm" href="?page=dapur&action=edit&id=<?= $r['id_dapur'] ?>">Edit</a>
                <form method="post" action="?page=dapur&action=dapur_destroy" style="display:inline" onsubmit="return confirm('Hapus SPPG?')">
                    <?= csrf_field() ?><input type="hidden" name="id_dapur" value="<?= $r['id_dapur'] ?>">
                    <button class="btn btn-danger btn-sm">Hapus</button>
                </form>
            </td>
        </tr><?php endforeach ?>
    </table></div>
    <?php
}

function render_dapur_form(PDO $pdo): void {
    $editing = ($_GET['action'] ?? '') === 'edit';
    $row = ['id_dapur'=>'','nama_dapur'=>'','alamat'=>'','kapasitas_porsi'=>''];
    if ($editing) {
        $st = $pdo->prepare("SELECT * FROM dapur_umum WHERE id_dapur=?");
        $st->execute([(int)$_GET['id']]);
        $row = $st->fetch() ?: $row;
    }
    ?>
    <h1><?= $editing ? 'Edit' : 'Tambah' ?> SPPG</h1>
    <form method="post" class="card" action="?page=dapur&action=<?= $editing?'dapur_update':'dapur_store' ?>">
        <?= csrf_field() ?>
        <?php if ($editing): ?><input type="hidden" name="id_dapur" value="<?= $row['id_dapur'] ?>"><?php endif ?>
        <div class="form-group"><label>Nama</label><input name="nama_dapur" required maxlength="100" value="<?= e($row['nama_dapur']) ?>"></div>
        <div class="form-group"><label>Alamat</label><input name="alamat" required maxlength="255" value="<?= e($row['alamat']) ?>"></div>
        <div class="form-group"><label>Kapasitas Porsi</label><input type="number" name="kapasitas_porsi" required min="1" value="<?= e($row['kapasitas_porsi']) ?>"></div>
        <button class="btn btn-primary">Simpan</button>
        <a href="?page=dapur" class="btn btn-secondary">Batal</a>
    </form>
    <?php
}

function render_pengiriman_index(PDO $pdo): void {
    $tgl_input = $_GET['tanggal'] ?? '';
    $tgl = date_filter_sql($tgl_input);
    $tgl_display = date_filter_display($tgl_input);
    $fs  = (int)($_GET['id_sekolah'] ?? 0);
    $sql = "SELECT p.*, s.nama_sekolah, m.nama_menu, d.nama_dapur FROM pengiriman_harian p
            JOIN sekolah s ON s.id_sekolah=p.id_sekolah
            JOIN paket_menu m ON m.id_menu=p.id_menu
            JOIN dapur_umum d ON d.id_dapur=p.id_dapur WHERE 1=1";
    $params = [];
    if ($tgl) { $sql .= " AND p.tanggal=?"; $params[] = $tgl; }
    if ($fs)  { $sql .= " AND p.id_sekolah=?"; $params[] = $fs; }
    $sql .= " ORDER BY p.tanggal DESC, p.id_pengiriman DESC LIMIT 200";
    $st = $pdo->prepare($sql); $st->execute($params);
    $rows = $st->fetchAll();
    $sekolah = $pdo->query("SELECT id_sekolah, nama_sekolah FROM sekolah ORDER BY nama_sekolah")->fetchAll();
    $groups = [];
    foreach ($rows as $r) {
        $groups[$r['tanggal']][] = $r;
    }
    ?>
    <div class="flex justify-between mb-2"><h1>Pengiriman Harian <span class="count-pill"><?= count($rows) ?></span></h1>
        <a href="?page=pengiriman&action=create" class="btn btn-primary">+ Catat Pengiriman</a></div>
    <form method="get" class="card mb-2 flex filter-bar">
        <input type="hidden" name="page" value="pengiriman">
        <div class="form-group" style="flex:1;margin:0"><label>Tanggal</label>
            <input type="text" name="tanggal" value="<?= e($tgl_display) ?>" placeholder="dd/mm/yyyy" inputmode="numeric" pattern="\d{2}/\d{2}/\d{4}" maxlength="10" aria-describedby="tanggal-help">
            <small id="tanggal-help" class="text-muted">Format: dd/mm/yyyy</small></div>
        <div class="form-group" style="flex:1;margin:0"><label>Sekolah</label>
            <select name="id_sekolah"><option value="">Semua sekolah</option>
            <?php foreach ($sekolah as $s): ?><option value="<?= $s['id_sekolah'] ?>" <?= $fs==$s['id_sekolah']?'selected':'' ?>><?= e($s['nama_sekolah']) ?></option><?php endforeach ?>
            </select></div>
        <button class="btn btn-secondary" style="align-self:flex-end">Filter</button>
        <a class="btn btn-secondary" style="align-self:flex-end" href="?page=pengiriman">Reset</a>
    </form>
    <?php if (!$groups): ?>
        <div class="card empty-state">
            <h2>Belum ada data pengiriman</h2>
            <p class="text-muted">Ubah filter tanggal/sekolah atau catat pengiriman baru.</p>
        </div>
    <?php else: foreach ($groups as $tanggal => $items):
        $totalDikirim = 0;
        $totalDiterima = 0;
        foreach ($items as $it) {
            if ($it['status'] !== 'dibatalkan') {
                $totalDikirim += (int)$it['porsi_dikirim'];
                $totalDiterima += (int)($it['porsi_diterima'] ?? 0);
            }
        }
        $tglLabel = date_filter_display($tanggal) ?: $tanggal;
        ?>
        <section class="card delivery-group">
            <div class="delivery-group-head">
                <div>
                    <h2><?= e($tglLabel) ?><?php if ($tanggal === date('Y-m-d')): ?> <span class="badge badge-blue">Hari ini</span><?php endif ?></h2>
                    <span class="text-muted"><?= count($items) ?> pengiriman</span>
                </div>
                <div class="delivery-summary">
                    <span>Dikirim: <strong><?= number_format($totalDikirim) ?></strong> porsi</span>
                    <span>Diterima: <strong><?= number_format($totalDiterima) ?></strong> porsi</span>
                </div>
            </div>
            <div class="delivery-list">
                <?php foreach ($items as $r): ?>
                <div class="delivery-row <?= $r['status'] === 'dibatalkan' ? 'bg-muted' : '' ?>">
                    <div class="delivery-main">
                        <div class="delivery-title">
                            <strong><?= e($r['nama_sekolah']) ?></strong>
                            <?= status_badge($r['status']) ?>
                        </div>
                        <div class="delivery-meta">
                            <span>Menu: <strong><?= e($r['nama_menu']) ?></strong></span>
                            <span>&middot;</span>
                            <span>SPPG: <?= e($r['nama_dapur']) ?></span>
                        </div>
                    </div>
                    <div class="delivery-right">
                        <div class="delivery-porsi">
                            <strong><?= number_format((int)$r['porsi_dikirim']) ?> porsi</strong>
                            <small class="text-muted">
                                <?= $r['porsi_diterima'] !== null ? 'Diterima: ' . number_format((int)$r['porsi_diterima']) : 'Belum dikonfirmasi' ?>
                            </small>
                        </div>
                        <a class="btn btn-secondary btn-sm" href="?page=pengiriman&action=show&id=<?= $r['id_pengiriman'] ?>">Detail</a>
                    </div>
                </div>
                <?php endforeach ?>
            </div>
        </section>
    <?php endforeach; endif ?>
    <?php
}

function render_pengiriman_form(PDO $pdo): void {
    $sekolah = $pdo->query("SELECT id_sekolah, nama_sekolah FROM sekolah ORDER BY nama_sekolah")->fetchAll();
    $dapur   = $pdo->query("SELECT id_dapur, nama_dapur FROM dapur_umum ORDER BY nama_dapur")->fetchAll();
    $menu    = $pdo->query("SELECT id_menu, nama_menu FROM paket_menu ORDER BY nama_menu")->fetchAll();
    ?>
    <h1>Catat Pengiriman</h1>
    <form method="post" class="card" action="?page=pengiriman&action=pengiriman_store">
        <?= csrf_field() ?>
        <div class="form-group"><label>Tanggal</label>
            <input type="date" name="tanggal" required value="<?= date('Y-m-d') ?>"></div>
        <div class="form-group"><label>SPPG</label>
            <select name="id_dapur" required><option value="">-- Pilih --</option>
            <?php foreach ($dapur as $d): ?><option value="<?= $d['id_dapur'] ?>"><?= e($d['nama_dapur']) ?></option><?php endforeach ?>
            </select></div>
        <div class="form-group"><label>Sekolah</label>
            <select name="id_sekolah" required><option value="">-- Pilih --</option>
            <?php foreach ($sekolah as $s): ?><option value="<?= $s['id_sekolah'] ?>"><?= e($s['nama_sekolah']) ?></option><?php endforeach ?>
            </select></div>
        <div class="form-group"><label>Menu</label>
            <select name="id_menu" required><option value="">-- Pilih --</option>
            <?php foreach ($menu as $m): ?><option value="<?= $m['id_menu'] ?>"><?= e($m['nama_menu']) ?></option><?php endforeach ?>
            </select></div>
        <div class="form-group"><label>Porsi Dikirim</label>
            <input type="number" name="porsi_dikirim" required min="1" value=""></div>
        <div class="form-group">
            <label><input type="checkbox" name="catat_pemakaian" value="1" checked> Catat pemakaian bahan otomatis (stok berkurang)</label>
        </div>
        <button class="btn btn-primary">Simpan</button>
        <a href="?page=pengiriman" class="btn btn-secondary">Batal</a>
    </form>
    <?php
}

function render_pengiriman_show(PDO $pdo): void {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare("SELECT p.*, s.nama_sekolah, m.nama_menu, d.nama_dapur FROM pengiriman_harian p
        JOIN sekolah s ON s.id_sekolah=p.id_sekolah
        JOIN paket_menu m ON m.id_menu=p.id_menu
        JOIN dapur_umum d ON d.id_dapur=p.id_dapur WHERE p.id_pengiriman=?");
    $st->execute([$id]);
    $p = $st->fetch() ?: die('Pengiriman tidak ditemukan.');
    ?>
    <h1>Pengiriman #<?= $id ?></h1>
    <div class="card">
        <table>
            <tr><th>Tanggal</th><td><?= e($p['tanggal']) ?></td></tr>
            <tr><th>Sekolah</th><td><?= e($p['nama_sekolah']) ?></td></tr>
            <tr><th>Menu</th><td><?= e($p['nama_menu']) ?></td></tr>
            <tr><th>SPPG</th><td><?= e($p['nama_dapur']) ?></td></tr>
            <tr><th>Porsi Dikirim</th><td><?= (int)$p['porsi_dikirim'] ?></td></tr>
            <tr><th>Porsi Diterima</th><td><?= $p['porsi_diterima']!==null ? (int)$p['porsi_diterima'] : '-' ?></td></tr>
            <tr><th>Status</th><td><?= status_badge($p['status']) ?></td></tr>
        </table>
    </div>
    <?php if (in_array($p['status'], ['direncanakan','dikirim'], true)): ?>
        <div class="card"><h2>Tandai Diterima</h2>
            <form method="post" action="?page=pengiriman&action=pengiriman_terima" class="flex">
                <?= csrf_field() ?>
                <input type="hidden" name="id_pengiriman" value="<?= $id ?>">
                <input type="number" name="porsi_diterima" min="0" max="<?= (int)$p['porsi_dikirim'] ?>"
                       value="<?= (int)$p['porsi_dikirim'] ?>" required style="flex:1">
                <button class="btn btn-primary">Simpan Penerimaan</button>
            </form>
        </div>
        <div class="card"><h2>Batalkan Pengiriman</h2>
            <p class="text-muted">Jika dibatalkan, stok bahan yang sudah dikurangi akan dikembalikan.</p>
            <form method="post" action="?page=pengiriman&action=pengiriman_batal" onsubmit="return confirm('Batalkan pengiriman ini?')">
                <?= csrf_field() ?>
                <input type="hidden" name="id_pengiriman" value="<?= $id ?>">
                <button class="btn btn-danger">Batalkan</button>
            </form>
        </div>
    <?php endif ?>
    <p><a href="?page=pengiriman" class="btn btn-secondary">Kembali</a></p>
    <?php
}

function render_stok_index(PDO $pdo): void {
    $rows = $pdo->query("SELECT * FROM bahan_baku ORDER BY nama_bahan")->fetchAll();
    ?>
    <div class="flex justify-between mb-2"><div><h1>Ringkasan Stok</h1>
        <p class="text-muted">Catat bahan baru atau buka detail bahan untuk memperbarui stok.</p></div>
        <a href="?page=stok&action=create" class="btn btn-primary" style="align-self:flex-start">+ Tambah Bahan</a></div>
    <?php if (($_GET['action'] ?? '') === 'create'): ?>
        <form method="post" class="card" action="?page=stok&action=bahan_store">
            <?= csrf_field() ?>
            <h2>Tambah Bahan Baru</h2>
            <div class="form-group"><label for="stok-nama">Nama bahan</label><input id="stok-nama" name="nama_bahan" required maxlength="100" placeholder="Contoh: Beras"></div>
            <div class="form-group"><label for="stok-satuan">Satuan</label><select id="stok-satuan" name="satuan" required><option value="kg">Kilogram (kg)</option><option value="liter">Liter</option><option value="pcs">Buah (pcs)</option></select></div>
            <p class="text-muted">Bahan baru dimulai dengan stok 0. Catat transaksi masuk untuk menambahkan jumlah stok.</p>
            <button class="btn btn-primary">Simpan Bahan</button>
            <a class="btn btn-secondary" href="?page=stok">Batal</a>
        </form>
    <?php endif ?>
    <div class="card"><table class="stack">
        <tr><th>Bahan</th><th>Satuan</th><th>Stok Saat Ini</th><th>Aksi</th></tr>
        <?php foreach ($rows as $r): ?><tr>
            <td data-label="Bahan"><?= e($r['nama_bahan']) ?></td><td data-label="Satuan"><?= e($r['satuan']) ?></td><td data-label="Stok"><?= e($r['stok']) ?></td>
            <td data-label="Aksi"><a class="btn btn-secondary btn-sm" href="?page=bahan&action=show&id=<?= $r['id_bahan'] ?>">Kelola</a></td>
        </tr><?php endforeach ?>
    </table></div>
    <?php
}

function render_laporan(PDO $pdo): void {
    $jenis = $_GET['jenis'] ?? 'porsi';
    $tgl_a = $_GET['tgl_awal']  ?? date('Y-m-01');
    $tgl_z = $_GET['tgl_akhir'] ?? date('Y-m-d');
    $hari  = $_GET['tanggal']   ?? date('Y-m-d');
    ?>
    <h1>Laporan</h1>
    <p>
        <a class="btn <?= $jenis==='porsi'?'btn-primary':'btn-secondary' ?>" href="?page=laporan&jenis=porsi">Porsi</a>
        <a class="btn <?= $jenis==='pemakaian'?'btn-primary':'btn-secondary' ?>" href="?page=laporan&jenis=pemakaian">Pemakaian Bahan</a>
        <a class="btn <?= $jenis==='alergi'?'btn-primary':'btn-secondary' ?>" href="?page=laporan&jenis=alergi">Siswa Alergi</a>
        <a class="btn <?= $jenis==='kebutuhan'?'btn-primary':'btn-secondary' ?>" href="?page=laporan&jenis=kebutuhan">Kebutuhan Bahan</a>
        <a class="btn <?= $jenis==='belum'?'btn-primary':'btn-secondary' ?>" href="?page=laporan&jenis=belum">Belum Menerima</a>
        <a class="btn <?= $jenis==='stok'?'btn-primary':'btn-secondary' ?>" href="?page=laporan&jenis=stok">Riwayat Stok</a>
    </p>
    <?php if ($jenis === 'belum'): ?>
    <form method="get" class="card mb-2 flex">
        <input type="hidden" name="page" value="laporan">
        <input type="hidden" name="jenis" value="belum">
        <div class="form-group" style="flex:1;margin:0"><label>Tanggal</label><input type="date" name="tanggal" value="<?= e($hari) ?>"></div>
        <button class="btn btn-secondary" style="align-self:flex-end">Filter</button>
        <a class="btn btn-primary" style="align-self:flex-end"
           href="?page=laporan&jenis=belum&tanggal=<?= e($hari) ?>&export=csv">Export CSV</a>
    </form>
    <?php else: ?>
    <form method="get" class="card mb-2 flex">
        <input type="hidden" name="page" value="laporan">
        <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
        <div class="form-group" style="flex:1;margin:0"><label>Dari</label><input type="date" name="tgl_awal" value="<?= e($tgl_a) ?>"></div>
        <div class="form-group" style="flex:1;margin:0"><label>Sampai</label><input type="date" name="tgl_akhir" value="<?= e($tgl_z) ?>"></div>
        <button class="btn btn-secondary" style="align-self:flex-end">Filter</button>
        <a class="btn btn-primary" style="align-self:flex-end"
           href="?page=laporan&jenis=<?= $jenis ?>&tgl_awal=<?= e($tgl_a) ?>&tgl_akhir=<?= e($tgl_z) ?>&export=csv">Export CSV</a>
    </form>
    <?php endif ?>
    <div class="card">
    <?php if ($jenis === 'porsi'):
        $st = $pdo->prepare("SELECT p.tanggal, s.nama_sekolah, m.nama_menu, d.nama_dapur, p.porsi_dikirim, p.porsi_diterima, p.status
            FROM pengiriman_harian p
            JOIN sekolah s ON s.id_sekolah=p.id_sekolah
            JOIN paket_menu m ON m.id_menu=p.id_menu
            JOIN dapur_umum d ON d.id_dapur=p.id_dapur
            WHERE p.tanggal BETWEEN ? AND ? ORDER BY p.tanggal, s.nama_sekolah");
        $st->execute([$tgl_a, $tgl_z]);
        $rows = $st->fetchAll();
        $tk = 0; $tt = 0;
        if (!$rows): ?><p class="text-muted">Tidak ada data pada rentang ini.</p>
        <?php else: ?><table>
            <tr><th>Tanggal</th><th>Sekolah</th><th>Menu</th><th>SPPG</th><th>Dikirim</th><th>Diterima</th><th>Status</th></tr>
            <?php foreach ($rows as $r):
                if ($r['status'] !== 'dibatalkan') { $tk += (int)$r['porsi_dikirim']; $tt += (int)$r['porsi_diterima']; }
                ?><tr>
                <td><?= e($r['tanggal']) ?></td><td><?= e($r['nama_sekolah']) ?></td>
                <td><?= e($r['nama_menu']) ?></td><td><?= e($r['nama_dapur']) ?></td>
                <td><?= (int)$r['porsi_dikirim'] ?></td>
                <td><?= $r['porsi_diterima'] !== null ? (int)$r['porsi_diterima'] : '-' ?></td>
                <td><?= status_badge($r['status']) ?></td>
            </tr><?php endforeach ?>
            <tr><th colspan="4">Total (non-batal)</th><th><?= $tk ?></th><th><?= $tt ?></th><th></th></tr>
        </table><?php endif;
    elseif ($jenis === 'pemakaian'):
        $st = $pdo->prepare("SELECT t.tanggal, b.nama_bahan, b.satuan, SUM(t.jumlah) AS total,
            GROUP_CONCAT(t.referensi SEPARATOR '; ') AS refs
            FROM stok_transaksi t JOIN bahan_baku b ON b.id_bahan=t.id_bahan
            WHERE t.tipe='keluar' AND t.tanggal BETWEEN ? AND ?
            GROUP BY t.tanggal, b.id_bahan ORDER BY t.tanggal DESC, b.nama_bahan");
        $st->execute([$tgl_a, $tgl_z]);
        $rows = $st->fetchAll();
        if (!$rows): ?><p class="text-muted">Belum ada pemakaian bahan pada rentang ini.</p>
        <?php else: ?><table>
            <tr><th>Tanggal</th><th>Bahan</th><th>Total Keluar</th><th>Referensi</th></tr>
            <?php foreach ($rows as $r): ?><tr>
                <td><?= e($r['tanggal']) ?></td><td><?= e($r['nama_bahan']) ?></td>
                <td><?= e($r['total']) ?> <?= e($r['satuan']) ?></td><td><?= e($r['refs'] ?: '-') ?></td>
            </tr><?php endforeach ?>
        </table><?php endif;
    elseif ($jenis === 'alergi'):
        $st = $pdo->query("SELECT s.nama_siswa, sk.nama_sekolah, s.kelas, b.nama_bahan, a.keterangan
            FROM alergi_siswa a
            INNER JOIN siswa s ON s.id_sekolah = a.id_sekolah AND s.id_siswa = a.id_siswa
            INNER JOIN sekolah sk ON sk.id_sekolah = a.id_sekolah
            INNER JOIN bahan_baku b ON b.id_bahan = a.id_bahan
            ORDER BY sk.nama_sekolah, s.kelas, s.nama_siswa, b.nama_bahan");
        $rows = $st->fetchAll();
        ?><h2 style="margin:0 0 12px">Daftar Siswa Alergi</h2>
        <?php if (!$rows): ?><p class="text-muted">Belum ada data alergi siswa.</p>
        <?php else: ?>
        <p class="text-muted"><?= count($rows) ?> catatan alergi.</p>
        <table class="stack">
            <tr><th>Nama Siswa</th><th>Sekolah</th><th>Kelas</th><th>Bahan Alergi</th><th>Keterangan</th></tr>
            <?php foreach ($rows as $r): ?><tr>
                <td data-label="Nama Siswa"><strong><?= e($r['nama_siswa']) ?></strong></td>
                <td data-label="Sekolah"><?= e($r['nama_sekolah']) ?></td>
                <td data-label="Kelas"><?= e($r['kelas']) ?></td>
                <td data-label="Bahan Alergi"><?= e($r['nama_bahan']) ?></td>
                <td data-label="Keterangan"><?= e($r['keterangan'] ?: '-') ?></td>
            </tr><?php endforeach ?>
        </table><?php endif;
    elseif ($jenis === 'kebutuhan'):
        $st = $pdo->prepare("SELECT b.nama_bahan, b.satuan, SUM(dmb.jumlah_per_porsi * p.porsi_dikirim) AS total
            FROM pengiriman_harian p
            INNER JOIN detail_menu_bahan dmb ON dmb.id_menu = p.id_menu
            INNER JOIN bahan_baku b ON b.id_bahan = dmb.id_bahan
            WHERE p.tanggal BETWEEN ? AND ? AND p.status <> 'dibatalkan'
            GROUP BY b.id_bahan, b.nama_bahan, b.satuan
            ORDER BY b.nama_bahan");
        $st->execute([$tgl_a, $tgl_z]);
        $rows = $st->fetchAll();
        ?><h2 style="margin:0 0 12px">Kebutuhan Bahan <?= e($tgl_a) ?> s/d <?= e($tgl_z) ?></h2>
        <?php if (!$rows): ?><p class="text-muted">Tidak ada pengiriman pada rentang ini.</p>
        <?php else: ?><table class="stack">
            <tr><th>Bahan</th><th>Total Kebutuhan</th><th>Satuan</th></tr>
            <?php foreach ($rows as $r): ?><tr>
                <td data-label="Bahan"><strong><?= e($r['nama_bahan']) ?></strong></td>
                <td data-label="Total Kebutuhan"><?= number_format((float)$r['total'], 2) ?></td>
                <td data-label="Satuan"><?= e($r['satuan']) ?></td>
            </tr><?php endforeach ?>
        </table><?php endif;
    elseif ($jenis === 'belum'):
        $st = $pdo->prepare("SELECT s.nama_sekolah, s.jenjang
            FROM sekolah s
            LEFT JOIN pengiriman_harian p ON p.id_sekolah = s.id_sekolah AND p.tanggal = ? AND p.status <> 'dibatalkan'
            WHERE p.id_pengiriman IS NULL
            ORDER BY s.nama_sekolah");
        $st->execute([$hari]);
        $rows = $st->fetchAll();
        ?><h2 style="margin:0 0 12px">Sekolah Belum Menerima &mdash; <?= e($hari) ?></h2>
        <?php if (!$rows): ?><p style="color:var(--acc);font-weight:600">Semua sekolah sudah menerima distribusi pada tanggal ini.</p>
        <?php else: ?>
        <p class="text-muted"><?= count($rows) ?> sekolah belum menerima distribusi.</p>
        <table class="stack">
            <tr><th>Sekolah</th><th>Jenjang</th></tr>
            <?php foreach ($rows as $r): ?><tr>
                <td data-label="Sekolah"><strong><?= e($r['nama_sekolah']) ?></strong></td>
                <td data-label="Jenjang"><?= e($r['jenjang']) ?></td>
            </tr><?php endforeach ?>
        </table><?php endif;
    else:
        $st = $pdo->prepare("SELECT t.*, b.nama_bahan, b.satuan
            FROM stok_transaksi t JOIN bahan_baku b ON b.id_bahan=t.id_bahan
            WHERE t.tanggal BETWEEN ? AND ? ORDER BY t.tanggal DESC, t.id_transaksi DESC");
        $st->execute([$tgl_a, $tgl_z]);
        $rows = $st->fetchAll();
        if (!$rows): ?><p class="text-muted">Belum ada transaksi stok pada rentang ini.</p>
        <?php else: ?><table>
            <tr><th>Tanggal</th><th>Bahan</th><th>Tipe</th><th>Jumlah</th><th>Referensi</th><th>Keterangan</th></tr>
            <?php foreach ($rows as $r): ?><tr>
                <td><?= e($r['tanggal']) ?></td><td><?= e($r['nama_bahan']) ?></td><td><?= e($r['tipe']) ?></td>
                <td><?= e($r['jumlah']) ?> <?= e($r['satuan']) ?></td>
                <td><?= e($r['referensi'] ?: '-') ?></td><td><?= e($r['keterangan'] ?: '-') ?></td>
            </tr><?php endforeach ?>
        </table><?php endif;
    endif ?>
    </div>
    <?php
}

// ============================================================
// LAYOUT + DISPATCH
// ============================================================
$nav = [
    'dashboard'  => 'Dashboard',
    'pengiriman' => 'Pengiriman',
    'sekolah'    => 'Sekolah',
    'siswa'      => 'Siswa',
    'menu'       => 'Paket Menu',
    'bahan'      => 'Bahan Baku',
    'stok'       => 'Stok',
    'dapur'      => 'SPPG',
    'laporan'    => 'Laporan',
];
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>MBG — Makan Bergizi Gratis</title>
<style>
:root{--bg:#FFF8E7;--card:#fff;--ink:#1B2838;--muted:#6b645c;--line:#e5dccb;--pri:#1B2838;--acc:#6B7B3A;--warn:#D4A574;--err:#E8735A}
*{box-sizing:border-box}
body{margin:0;font-family:system-ui,-apple-system,sans-serif;background:var(--bg);color:var(--ink);line-height:1.5}
.wrap{min-height:100vh}
nav{width:100%;background:var(--pri);color:#fff;padding:12px 24px;display:flex;align-items:center;gap:6px;flex-wrap:wrap}
nav .brand{font-weight:700;font-size:1.1rem;padding:6px 16px 6px 0;color:var(--warn);margin-right:12px}
nav a{display:block;color:#e5e7eb;text-decoration:none;padding:8px 11px;border-radius:6px;font-size:.95rem;transition:background .18s ease,color .18s ease,transform .18s ease}
nav a:hover{background:rgba(255,255,255,.12);color:#fff;transform:translateY(-1px)}
nav a.active{background:var(--warn);color:var(--pri);font-weight:700}
main{max-width:1100px;width:100%;margin:0 auto;padding:28px 24px 48px}
main{flex:1;padding:24px;max-width:1100px;width:100%}
h1{margin:0 0 12px;font-size:1.5rem}
h2{margin:0 0 12px;font-size:1.15rem}
h3{margin:12px 0 8px;font-size:1rem}
a{color:#2E6B8A}
.card{background:var(--card);border:1px solid var(--line);border-radius:8px;padding:16px;margin-bottom:16px}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px}
.dash-cols{grid-template-columns:2fr 1fr}
.stat{background:var(--card);border:1px solid var(--line);border-radius:8px;padding:14px}
.stat-value{font-size:1.6rem;font-weight:700}
.stat-label{font-size:.85rem;color:var(--muted)}
.flex{display:flex;gap:8px;align-items:center}
.justify-between{justify-content:space-between}
.mb-2{margin-bottom:14px}
.mt-2{margin-top:14px}
.text-muted{color:var(--muted);font-size:.9rem}
table{width:100%;border-collapse:collapse;font-size:.92rem}
th,td{text-align:left;padding:8px 10px;border-bottom:1px solid var(--line)}
th{font-weight:600;color:var(--muted);font-size:.82rem;text-transform:uppercase}
.form-group{margin-bottom:12px}
.form-group label{display:block;font-size:.85rem;font-weight:600;margin-bottom:4px}
input,select,textarea{width:100%;padding:7px 10px;border:1px solid #cbd5e1;border-radius:6px;font:inherit;background:#fff}
input[type=checkbox]{width:auto}
.btn{display:inline-block;padding:7px 14px;border-radius:6px;border:0;cursor:pointer;text-decoration:none;font:inherit;font-size:.9rem;font-weight:500}
.btn-sm{padding:4px 9px;font-size:.82rem}
.btn-primary{background:var(--pri);color:#fff}
.btn-secondary{background:#e5e7eb;color:var(--ink)}
.btn-danger{background:var(--err);color:#fff}
.badge{display:inline-block;padding:2px 8px;border-radius:12px;font-size:.78rem;font-weight:600}
.badge-gray{background:#e5e7eb;color:#374151}
.badge-blue{background:#dbeafe;color:#1e40af}
.badge-green{background:#dcfce7;color:#166534}
.badge-yellow{background:#fef3c7;color:#92400e}
.badge-red{background:#fee2e2;color:#991b1b}
.alert{padding:10px 14px;border-radius:6px;margin-bottom:14px;font-size:.92rem}
.alert-success{background:#dcfce7;color:#166534;border:1px solid #bbf7d0}
.alert-error{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}
.count-pill{display:inline-block;background:#e5e7eb;color:#374151;border-radius:999px;padding:2px 9px;font-size:.78rem;vertical-align:middle}
.table-responsive{overflow-x:auto}
.text-right{text-align:right}
.bg-muted{background:#f8f7f4;color:#8b8175}
.school-group{animation:rise-in .35s ease both}
.school-heading{display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--line);padding-bottom:12px;margin-bottom:14px}
.school-heading h2{margin:0 0 2px}
.class-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:12px}
.class-group{border:1px solid var(--line);border-radius:7px;background:#fff}
.class-heading{display:flex;justify-content:space-between;align-items:center;padding:9px 11px;background:#f6f2e9;border-bottom:1px solid var(--line);font-size:.9rem}
.class-heading span{font-size:.78rem;color:var(--muted)}
.student-list{padding:2px 10px}
.student-row{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:9px 2px;border-bottom:1px solid #f0ece5}
.student-row:last-child{border-bottom:0}
.student-row a:first-child{display:flex;flex-direction:column;text-decoration:none;color:var(--ink);min-width:0}
.student-row a:first-child:hover strong{color:#2E6B8A}
.student-row small{color:var(--muted);font-size:.75rem;margin-top:1px}
.school-detail-class{margin-bottom:12px}
.empty-state{text-align:center;padding:32px}
.student-preview{display:flex;align-items:center;gap:7px;flex-wrap:wrap;padding:9px 2px;font-size:.86rem}
.preview-name{background:#f6f2e9;border:1px solid var(--line);border-radius:999px;padding:5px 9px;color:var(--ink)}

.delivery-group{animation:rise-in .35s ease both}
.delivery-group-head{display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;padding-bottom:12px;margin-bottom:4px;border-bottom:1px solid var(--line)}
.delivery-group-head h2{margin:0 0 2px}
.delivery-summary{display:flex;gap:14px;flex-wrap:wrap;font-size:.88rem;color:var(--muted)}
.delivery-summary strong{color:var(--ink)}
.delivery-list{display:flex;flex-direction:column}
.delivery-row{display:flex;justify-content:space-between;align-items:center;gap:14px;padding:12px 6px;border-bottom:1px solid #f0ece5;transition:background .15s ease}
.delivery-row:last-child{border-bottom:0}
.delivery-row:hover{background:#faf7f0}
.delivery-title{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:3px}
.delivery-meta{display:flex;gap:6px;flex-wrap:wrap;font-size:.86rem;color:var(--muted)}
.delivery-right{display:flex;align-items:center;gap:14px;flex-shrink:0}
.delivery-porsi{text-align:right;display:flex;flex-direction:column}
.delivery-porsi small{font-size:.78rem}
@keyframes rise-in{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}
@media (prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:.01ms!important;transition-duration:.01ms!important}}
.recent-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.recent-item{border:1px solid var(--line);border-radius:8px;padding:8px 10px;background:#fff}
.recent-top{display:flex;justify-content:space-between;align-items:center;gap:6px}
.recent-top strong{font-size:.88rem;min-width:0}
.recent-meta{display:flex;justify-content:space-between;gap:6px;margin-top:4px;font-size:.76rem;color:var(--muted)}

/* --- TABLET --- */
@media(max-width:900px){
  h1{font-size:1.45rem}
  .class-grid{grid-template-columns:repeat(auto-fit,minmax(230px,1fr))}
}

/* --- MOBILE --- */
@media(max-width:640px){
  main{padding:16px 12px 36px}
  h1{font-size:1.25rem}
  h2{font-size:1.05rem}
  .card{padding:14px}
  .flex{flex-wrap:wrap}
  .filter-bar{flex-direction:column;align-items:stretch}
  .filter-bar>*{width:100%;margin:0}
  .class-grid{grid-template-columns:1fr}
  .dash-cols{grid-template-columns:1fr}
  .recent-grid{grid-template-columns:1fr}
  .delivery-group-head{align-items:flex-start}
  input,select,textarea{font-size:16px;padding:10px 12px}
  .btn{padding:10px 15px}
  .btn-sm{padding:8px 12px;font-size:.85rem}
  .card>table:not(.stack){display:block;overflow-x:auto;white-space:nowrap}
  table.stack{display:block;width:100%}
  table.stack tr:first-child{display:none}
  table.stack tr{display:block;border:1px solid var(--line);border-radius:10px;padding:4px 12px;margin-bottom:12px;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.05)}
  table.stack td{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:9px 0;border-bottom:1px solid #f0ece5;text-align:right;border-left:0}
  table.stack td:last-child{border-bottom:0}
  table.stack td::before{content:attr(data-label);font-weight:700;color:var(--muted);font-size:.75rem;text-transform:uppercase;flex-shrink:0}
  table.stack td[data-label="Aksi"]{justify-content:flex-end;gap:8px}
  table.stack td[data-label="Aksi"]::before{display:none}
  table.stack td[data-label="Aksi"] .btn{flex:1}
  table.stack td[data-label="Aksi"] form{flex:1}
  table.stack td[data-label="Aksi"] form .btn{width:100%}
}

@media(max-width:768px){nav{padding:12px 16px;gap:4px}nav .brand{width:100%;padding-bottom:6px;margin-right:0}nav a{font-size:.88rem;padding:7px 9px}main{padding:22px 16px 40px}.delivery-row{flex-direction:column;align-items:flex-start}.delivery-right{width:100%;justify-content:space-between}.delivery-porsi{text-align:left}}
</style>
</head>
<body>
<div class="wrap">
<nav>
    <div class="brand">MBG Monitor</div>
    <?php foreach ($nav as $k => $label): ?>
        <a href="?page=<?= $k ?>" class="<?= $page===$k?'active':'' ?>"><?= e($label) ?></a>
    <?php endforeach ?>
</nav>
<main>
<?php
flash_out();
switch ($page) {
    case 'dashboard':  render_dashboard($pdo); break;
    case 'sekolah':
        if ($action === 'create' || $action === 'edit' || $action === 'show') render_sekolah_form($pdo);
        else render_sekolah_index($pdo);
        break;
    case 'siswa':
        if ($action === 'create' || $action === 'edit') render_siswa_form($pdo);
        elseif ($action === 'show') render_siswa_show($pdo);
        else render_siswa_index($pdo);
        break;
    case 'bahan':
        if ($action === 'create' || $action === 'edit' || $action === 'show') render_bahan_form($pdo);
        else render_bahan_index($pdo);
        break;
    case 'menu':
        if ($action === 'create' || $action === 'edit' || $action === 'show') render_menu_form($pdo);
        else render_menu_index($pdo);
        break;
    case 'dapur':
        if ($action === 'create' || $action === 'edit') render_dapur_form($pdo);
        else render_dapur_index($pdo);
        break;
    case 'pengiriman':
        if ($action === 'create') render_pengiriman_form($pdo);
        elseif ($action === 'show') render_pengiriman_show($pdo);
        else render_pengiriman_index($pdo);
        break;
    case 'stok':       render_stok_index($pdo); break;
    case 'laporan':    render_laporan($pdo); break;
    default:           echo '<h1>404</h1><p>Halaman tidak ditemukan.</p>';
}
?>
</main>
</div>
</body>
</html>