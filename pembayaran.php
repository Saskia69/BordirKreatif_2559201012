<?php
session_start();
require_once 'koneksi.php';

if (!isset($koneksi) && isset($conn)) {
    $koneksi = $conn;
}
if (!isset($koneksi) && isset($mysqli)) {
    $koneksi = $mysqli;
}
if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    die("Koneksi database tidak ditemukan. Periksa koneksi.php");
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$koneksi->set_charset('utf8mb4');

function aman($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function rp($v) {
    return 'Rp ' . number_format((float)$v, 0, ',', '.');
}

function satu(mysqli $db, string $sql, string $param): ?array {
    $stmt = $db->prepare($sql);
    $stmt->bind_param('s', $param);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$metode_list = ['tunai', 'transfer', 'qris'];

$input = [
    'id_pembayaran' => '',
    'id_pesanan'    => '',
    'tanggal_bayar' => date('Y-m-d'),
    'metode_bayar'  => 'tunai',
    'jumlah_bayar'  => ''
];
$asal = null;
$message = '';
$edit = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('Permintaan tidak valid.');
    }

    $aksi = $_POST['aksi'] ?? '';
    $id = strtoupper(trim((string)($_POST['id_pembayaran'] ?? '')));
    $tx = false;

    try {
        if ($id === '' || strlen($id) > 5) {
            throw new RuntimeException('ID pembayaran wajib diisi (maksimal 5 karakter).');
        }

        if ($aksi === 'delete') {
            $koneksi->begin_transaction();
            $tx = true;

            $s = $koneksi->prepare('DELETE FROM tbl_pembayaran_012 WHERE id_pembayaran = ?');
            $s->bind_param('s', $id);
            $s->execute();
            $s->close();

            $koneksi->commit();
            $tx = false;

            header('Location: pembayaran.php?success=3');
            exit;
        }

        if (!in_array($aksi, ['create', 'update'], true)) {
            throw new RuntimeException('Aksi tidak valid.');
        }

        $edit = $aksi === 'update';
        foreach ($input as $k => $v) {
            if (isset($_POST[$k])) {
                $input[$k] = trim((string)$_POST[$k]);
            }
        }
        $input['id_pembayaran'] = $id;

        $ps = strtoupper($input['id_pesanan']);
        $m  = strtolower($input['metode_bayar']);
        $dt = DateTime::createFromFormat('!Y-m-d', $input['tanggal_bayar']);

        $jumlah_raw = str_replace(',', '.', $input['jumlah_bayar']);
        $jumlah_ok = is_numeric($jumlah_raw) && preg_match('/^\d+(\.\d{1,2})?$/', $jumlah_raw);
        $jumlah_bayar = $jumlah_ok ? (float)$jumlah_raw : 0.0;

        if (
            !$dt || $dt->format('Y-m-d') !== $input['tanggal_bayar'] ||
            !in_array($m, $metode_list, true) ||
            !$jumlah_ok || $jumlah_bayar <= 0 || $jumlah_bayar > 9999999999.99 ||
            ($aksi === 'create' && ($ps === '' || strlen($ps) > 4))
        ) {
            throw new RuntimeException('Lengkapi data pembayaran dengan benar (jumlah bayar harus lebih dari 0).');
        }

        $tanggal = $dt->format('Y-m-d');

        $koneksi->begin_transaction();
        $tx = true;

        $lama_data = null;
        if ($aksi !== 'create') {
            $lama_data = satu($koneksi, 'SELECT * FROM tbl_pembayaran_012 WHERE id_pembayaran = ? FOR UPDATE', $id);
            if (!$lama_data) {
                throw new RuntimeException('Pembayaran tidak ditemukan.');
            }
            $ps = $lama_data['id_pesanan'];
        }

        $induk = satu($koneksi, 'SELECT id_pesanan FROM tbl_pesanan_012 WHERE id_pesanan = ? FOR UPDATE', $ps);
        if (!$induk) {
            throw new RuntimeException('Pesanan tidak ditemukan.');
        }

        // Hitung total transaksi dari detail pesanan
        $stmt_tot = $koneksi->prepare(
            'SELECT COALESCE(SUM(CAST(jumlah AS DECIMAL(20,2)) * tarif), 0) AS total_transaksi
             FROM tbl_detail_pesanan_012
             WHERE id_pesanan = ?'
        );
        $stmt_tot->bind_param('s', $ps);
        $stmt_tot->execute();
        $total_transaksi = (float)($stmt_tot->get_result()->fetch_assoc()['total_transaksi'] ?? 0);
        $stmt_tot->close();

        if ($total_transaksi <= 0) {
            throw new RuntimeException('Pesanan belum memiliki detail layanan (total transaksi Rp 0).');
        }

        if ($aksi === 'create') {
            $stmt_byr = $koneksi->prepare(
                'SELECT COALESCE(SUM(jumlah_bayar), 0) AS total_lain
                 FROM tbl_pembayaran_012
                 WHERE id_pesanan = ?'
            );
            $stmt_byr->bind_param('s', $ps);
        } else {
            $stmt_byr = $koneksi->prepare(
                'SELECT COALESCE(SUM(jumlah_bayar), 0) AS total_lain
                 FROM tbl_pembayaran_012
                 WHERE id_pesanan = ? AND id_pembayaran <> ?'
            );
            $stmt_byr->bind_param('ss', $ps, $id);
        }
        $stmt_byr->execute();
        $total_lain = (float)($stmt_byr->get_result()->fetch_assoc()['total_lain'] ?? 0);
        $stmt_byr->close();

        $sisa_tersedia = $total_transaksi - $total_lain;
        if ($jumlah_bayar > $sisa_tersedia + 0.01) {
            throw new RuntimeException('Jumlah bayar melebihi sisa tagihan (' . rp($sisa_tersedia) . ').');
        }

        if ($aksi === 'create') {
            $s = $koneksi->prepare(
                'INSERT INTO tbl_pembayaran_012
                 (id_pembayaran, id_pesanan, tanggal_bayar, metode_bayar, jumlah_bayar)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $s->bind_param('ssssd', $id, $ps, $tanggal, $m, $jumlah_bayar);
        } else {
            $s = $koneksi->prepare(
                'UPDATE tbl_pembayaran_012
                 SET tanggal_bayar = ?, metode_bayar = ?, jumlah_bayar = ?
                 WHERE id_pembayaran = ?'
            );
            $s->bind_param('ssds', $tanggal, $m, $jumlah_bayar, $id);
        }

        $s->execute();
        $s->close();

        $koneksi->commit();
        $tx = false;

        header('Location: pembayaran.php?success=' . ($edit ? '2' : '1'));
        exit;
    } catch (Throwable $e) {
        if ($tx) {
            $koneksi->rollback();
        }
        if ($e instanceof mysqli_sql_exception) {
            error_log($e->getMessage());
            $message = match ($e->getCode()) {
                1062 => 'ID pembayaran sudah terdaftar!',
                1452 => 'Data pesanan tidak valid.',
                1451 => 'Data masih digunakan pada tabel lain.',
                default => 'Operasi database gagal. Periksa struktur tabel.'
            };
        } else {
            $message = $e->getMessage();
        }
    }
}

if (isset($_GET['edit']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $id_edit = trim((string)$_GET['edit']);
    $data = satu($koneksi, 'SELECT * FROM tbl_pembayaran_012 WHERE id_pembayaran = ?', $id_edit);
    if ($data) {
        $input = array_merge($input, $data);
        $asal = $data;
        $edit = true;
    } else {
        $message = 'Data pembayaran tidak ditemukan.';
    }
}

// Ringkasan tiap pesanan (total transaksi, total bayar, sisa tagihan) sesuai uass.
$pesanan_rows = $koneksi->query(
    'SELECT p.id_pesanan, p.tanggal_pesanan, p.tanggal_selesai,
            pl.nama_pelanggan,
            COALESCE(dp.total_transaksi, 0) AS total_transaksi,
            COALESCE(byr.total_bayar, 0) AS total_bayar
     FROM tbl_pesanan_012 p
     LEFT JOIN tbl_pelanggan_012 pl ON pl.id_pelanggan = p.id_pelanggan
     LEFT JOIN (
         SELECT id_pesanan, SUM(CAST(jumlah AS DECIMAL(20,2)) * tarif) AS total_transaksi
         FROM tbl_detail_pesanan_012
         GROUP BY id_pesanan
     ) dp ON dp.id_pesanan = p.id_pesanan
     LEFT JOIN (
         SELECT id_pesanan, SUM(jumlah_bayar) AS total_bayar
         FROM tbl_pembayaran_012
         GROUP BY id_pesanan
     ) byr ON byr.id_pesanan = p.id_pesanan
     ORDER BY p.id_pesanan ASC'
)->fetch_all(MYSQLI_ASSOC);

$pesanan = [];
$sisa_map = [];
foreach ($pesanan_rows as $p) {
    $tot  = (float)$p['total_transaksi'];
    $byr  = (float)$p['total_bayar'];
    $sisa = max(0, $tot - $byr);
    $p['sisa_tagihan'] = $sisa;
    $pesanan[] = $p;
    $sisa_map[$p['id_pesanan']] = $sisa;
}

$result = $koneksi->query(
    'SELECT b.id_pembayaran, b.id_pesanan, b.tanggal_bayar, b.metode_bayar, b.jumlah_bayar,
            pl.nama_pelanggan,
            COALESCE(dp.total_transaksi, 0) AS total_transaksi,
            COALESCE(byr.total_bayar, 0) AS total_bayar
     FROM tbl_pembayaran_012 b
     LEFT JOIN tbl_pesanan_012 p ON p.id_pesanan = b.id_pesanan
     LEFT JOIN tbl_pelanggan_012 pl ON pl.id_pelanggan = p.id_pelanggan
     LEFT JOIN (
         SELECT id_pesanan, SUM(CAST(jumlah AS DECIMAL(20,2)) * tarif) AS total_transaksi
         FROM tbl_detail_pesanan_012
         GROUP BY id_pesanan
     ) dp ON dp.id_pesanan = b.id_pesanan
     LEFT JOIN (
         SELECT id_pesanan, SUM(jumlah_bayar) AS total_bayar
         FROM tbl_pembayaran_012
         GROUP BY id_pesanan
     ) byr ON byr.id_pesanan = b.id_pesanan
     ORDER BY b.tanggal_bayar DESC, b.id_pembayaran ASC'
);

$pesan_sukses = [
    '1' => 'Pembayaran berhasil ditambahkan!',
    '2' => 'Pembayaran berhasil diperbarui!',
    '3' => 'Pembayaran berhasil dihapus!'
];
$success = (string)($_GET['success'] ?? '');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Pembayaran - Bordir Kreatif</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
       href="https://fonts.googleapis.com/css2?family=Fredoka:wght@500;600;700&family=Nunito:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"/>
    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    <link rel="stylesheet" href="CSS/style.css">
</head>
<body>
    <header>
        <div class="logo">Bordir Kreatif</div>
        <nav>
            <ul>
                <li><a href="index.php">Home</a></li>
                <li><a href="kategori.php">Data Kategori</a></li>
                <li><a href="layanan.php">Data Layanan</a></li>
                <li><a href="pelanggan.php">Data Pelanggan</a></li>
                <li><a href="pesanan.php">Data Pesanan</a></li>
                <li><a href="detail_pesanan.php">Detail Pesanan</a></li>
                <li><a href="pembayaran.php" class="nav-link active">Data Pembayaran</a></li>
            </ul>
        </nav>
    </header>

    <div class="sidebar">
        <h2>🧵 BORDIR</h2>
        <a href="index.php">🏠 Dashboard</a>
        <a href="kategori.php">🏷️ Data Kategori</a>
        <a href="layanan.php">🪡 Data Layanan</a>
        <a href="pelanggan.php">👤 Data Pelanggan</a>
        <a href="pesanan.php">🧾 Data Pesanan</a>
        <a href="detail_pesanan.php">📄 Detail Pesanan</a>
        <a href="pembayaran.php" class="active">💳 Data Pembayaran</a>
    </div>

    <div class="container">
        <h2>💳 Data Pembayaran</h2>

        <?php if ($message !== ''): ?>
            <div class="alert error"><?= aman($message); ?></div>
        <?php endif; ?>

        <?php if (isset($pesan_sukses[$success])): ?>
            <div class="alert success"><?= aman($pesan_sukses[$success]); ?></div>
        <?php endif; ?>

        <form method="POST" action="pembayaran.php">
            <h3><?= $edit ? '✏️ Edit Pembayaran' : '➕ Tambah Pembayaran'; ?></h3>
            <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="aksi" value="<?= $edit ? 'update' : 'create'; ?>">

            <label for="id_pembayaran">ID Pembayaran:</label>
            <input id="id_pembayaran" name="id_pembayaran" maxlength="5" placeholder="Contoh: BY001"
                   value="<?= aman($input['id_pembayaran']); ?>" <?= $edit ? 'readonly' : ''; ?> required>

            <label for="id_pesanan">Pesanan:</label>
            <select id="id_pesanan" name="id_pesanan" <?= $edit ? 'disabled' : ''; ?> required>
                <option value="">-- Pilih Pesanan --</option>
                <?php foreach ($pesanan as $p):
                    $selected = $p['id_pesanan'] === ($asal['id_pesanan'] ?? $input['id_pesanan']);
                    if (!$selected && $p['sisa_tagihan'] <= 0) continue;
                    $sisa_edit = $selected && $edit ? ($p['sisa_tagihan'] + (float)($asal['jumlah_bayar'] ?? 0)) : $p['sisa_tagihan'];
                ?>
                    <option value="<?= aman($p['id_pesanan']); ?>"
                            data-total="<?= aman($p['total_transaksi']); ?>"
                            data-bayar="<?= aman($p['total_bayar']); ?>"
                            data-sisa="<?= aman($sisa_edit); ?>"
                            data-pelanggan="<?= aman($p['nama_pelanggan'] ?? '-'); ?>"
                        <?= $selected ? 'selected' : ''; ?>>
                        <?= aman($p['id_pesanan'] . ' - ' . ($p['nama_pelanggan'] ?? '-') . ' (Sisa: ' . rp($p['sisa_tagihan']) . ')'); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <?php if ($edit): ?>
                <input type="hidden" name="id_pesanan" value="<?= aman($asal['id_pesanan'] ?? $input['id_pesanan']); ?>">
            <?php endif; ?>

            <label for="pelanggan_info">Pelanggan:</label>
            <input id="pelanggan_info" readonly>

            <label for="total_transaksi_info">Total Transaksi:</label>
            <input id="total_transaksi_info" readonly>

            <label for="total_bayar_info">Total Sudah Dibayar:</label>
            <input id="total_bayar_info" readonly>

            <label for="sisa_info">Sisa Tagihan:</label>
            <input id="sisa_info" readonly>

            <label for="tanggal_bayar">Tanggal Bayar:</label>
            <input type="date" id="tanggal_bayar" name="tanggal_bayar"
                   value="<?= aman($input['tanggal_bayar']); ?>" required>

            <label for="metode_bayar">Metode Pembayaran:</label>
            <select id="metode_bayar" name="metode_bayar">
                <?php foreach ($metode_list as $m): ?>
                    <option value="<?= aman($m); ?>"
                        <?= strtolower($input['metode_bayar']) === $m ? 'selected' : ''; ?>>
                        <?= aman(strtoupper($m)); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="jumlah_bayar">Jumlah Bayar (Rp):</label>
            <input type="number" step="0.01" min="0.01" max="9999999999.99"
                   id="jumlah_bayar" name="jumlah_bayar" placeholder="Contoh: 150000"
                   value="<?= aman($input['jumlah_bayar']); ?>" required>

            <button type="submit"><?= $edit ? '💾 Update' : '✅ Tambah'; ?></button>
            <?php if ($edit): ?>
                <a href="pembayaran.php" class="btn-cancel">Batal</a>
            <?php endif; ?>
        </form>

        <h3>📋 Daftar Pembayaran</h3>
        <table>
            <thead>
                <tr>
                    <th>ID Bayar</th>
                    <th>Pesanan</th>
                    <th>Pelanggan</th>
                    <th>Tanggal</th>
                    <th>Metode</th>
                    <th>Jumlah Bayar</th>
                    <th>Total Transaksi</th>
                    <th>Sisa Tagihan</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$result->num_rows): ?>
                    <tr>
                        <td colspan="10" style="text-align:center;">Belum ada data pembayaran.</td>
                    </tr>
                <?php endif; ?>
                <?php while ($r = $result->fetch_assoc()):
                    $tot  = (float)($r['total_transaksi'] ?? 0);
                    $byr  = (float)($r['total_bayar'] ?? 0);
                    $sisa = max(0, $tot - $byr);
                    $lunas = ($tot > 0 && $sisa <= 0.01);
                ?>
                    <tr>
                        <td><?= aman($r['id_pembayaran']); ?></td>
                        <td><?= aman($r['id_pesanan']); ?></td>
                        <td><?= aman($r['nama_pelanggan'] ?? '-'); ?></td>
                        <td><?= aman($r['tanggal_bayar']); ?></td>
                        <td><?= aman(strtoupper($r['metode_bayar'])); ?></td>
                        <td><?= aman(rp($r['jumlah_bayar'])); ?></td>
                        <td><?= aman(rp($tot)); ?></td>
                        <td><?= aman(rp($sisa)); ?></td>
                        <td><?= $lunas ? 'Lunas' : 'Belum Lunas'; ?></td>
                        <td>
                            <a class="btn-edit" href="pembayaran.php?edit=<?= urlencode($r['id_pembayaran']); ?>">Edit</a>
                            <form method="POST" action="pembayaran.php" style="display:inline;"
                                  onsubmit="return confirm('Hapus pembayaran ini?');">
                                <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']); ?>">
                                <input type="hidden" name="aksi" value="delete">
                                <input type="hidden" name="id_pembayaran" value="<?= aman($r['id_pembayaran']); ?>">
                                <button type="submit" class="btn-delete">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>

        <a href="index.php" class="btn-back">⬅️ Kembali ke Dashboard</a>
    </div>

    <script>
        const ps = document.getElementById('id_pesanan');
        const rupiah = n => 'Rp ' + Number(n).toLocaleString('id-ID');

        function hitung() {
            const o = ps.selectedOptions[0];
            const d = o?.dataset || {};

            for (const [id, v] of Object.entries({
                pelanggan_info: d.pelanggan || '-',
                total_transaksi_info: rupiah(Number(d.total || 0)),
                total_bayar_info: rupiah(Number(d.bayar || 0)),
                sisa_info: rupiah(Number(d.sisa || 0))
            })) {
                const el = document.getElementById(id);
                if (el) el.value = v;
            }
        }

        ps.addEventListener('change', hitung);
        hitung();
    </script>

    <footer>
        <p>&copy; 2026 Bordir Kreatif. All rights reserved.</p>
        <p>
            <a href="https://www.instagram.com/syashaa13?igsh=MWJrNjFucHBuMmFmMg==" target="_blank"><i class="fa-brands fa-instagram"></i>Instagram</a>
            <a href="https://www.tiktok.com/@syavct?_r=1&_t=ZS-973bNWDqraL" target="_blank"><i class="fa-brands fa-tiktok"></i>TikTok</a>
            <a href="https://t.me/Saskia1307" target="_blank"><i class="fa-brands fa-telegram"></i>Telegram</a>
        </p>
        <p>Contact: <a href="mailto:saskiaktb06@gmail.com">saskiaktb06@gmail.com</a></p>
    </footer>
</body>
</html>