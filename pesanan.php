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

$koneksi->set_charset("utf8mb4");

function aman($nilai) {
    return htmlspecialchars((string)$nilai, ENT_QUOTES, 'UTF-8');
}

function valid_tanggal($tgl) {
    $dt = DateTime::createFromFormat('Y-m-d', $tgl);
    return $dt && $dt->format('Y-m-d') === $tgl;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";
$edit_pesanan = null;

$pelanggan_list = [];
$res_pl = $koneksi->query("SELECT id_pelanggan, nama_pelanggan FROM tbl_pelanggan_012 ORDER BY id_pelanggan ASC");
if ($res_pl) {
    while ($pl = $res_pl->fetch_assoc()) {
        $pelanggan_list[] = $pl;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token'] ?? ''
    )) {
        die("Permintaan tidak valid.");
    }

    $aksi = $_POST['aksi'] ?? '';

    try {
        if ($aksi === 'create') {
            $id_pesanan      = strtoupper(trim($_POST['id_pesanan'] ?? ''));
            $id_pelanggan    = strtoupper(trim($_POST['id_pelanggan'] ?? ''));
            $tanggal_pesanan = trim($_POST['tanggal_pesanan'] ?? '');
            $tanggal_selesai = trim($_POST['tanggal_selesai'] ?? '');

            if (
                $id_pesanan === '' ||
                $id_pelanggan === '' ||
                $tanggal_pesanan === '' ||
                $tanggal_selesai === ''
            ) {
                $message = "Semua field wajib diisi!";
            } elseif (strlen($id_pesanan) > 4 || strlen($id_pelanggan) > 4) {
                $message = "Panjang ID melebihi batas kolom!";
            } elseif (!valid_tanggal($tanggal_pesanan) || !valid_tanggal($tanggal_selesai)) {
                $message = "Format tanggal tidak valid!";
            } elseif ($tanggal_selesai < $tanggal_pesanan) {
                $message = "Tanggal selesai tidak boleh lebih awal dari tanggal pesanan!";
            } else {
                $cek = $koneksi->prepare(
                    "SELECT id_pesanan FROM tbl_pesanan_012 WHERE id_pesanan = ?"
                );
                $cek->bind_param("s", $id_pesanan);
                $cek->execute();
                $cek->store_result();

                if ($cek->num_rows > 0) {
                    $message = "ID Pesanan sudah terdaftar!";
                } else {
                    $stmt = $koneksi->prepare(
                        "INSERT INTO tbl_pesanan_012 (id_pesanan, id_pelanggan, tanggal_pesanan, tanggal_selesai) VALUES (?, ?, ?, ?)"
                    );
                    $stmt->bind_param("ssss", $id_pesanan, $id_pelanggan, $tanggal_pesanan, $tanggal_selesai);
                    $stmt->execute();
                    $stmt->close();

                    $cek->close();
                    header("Location: pesanan.php?success=1");
                    exit();
                }
                $cek->close();
            }
        }

        if ($aksi === 'update') {
            $id_pesanan      = strtoupper(trim($_POST['id_pesanan'] ?? ''));
            $id_pelanggan    = strtoupper(trim($_POST['id_pelanggan'] ?? ''));
            $tanggal_pesanan = trim($_POST['tanggal_pesanan'] ?? '');
            $tanggal_selesai = trim($_POST['tanggal_selesai'] ?? '');

            if (
                $id_pesanan === '' ||
                $id_pelanggan === '' ||
                $tanggal_pesanan === '' ||
                $tanggal_selesai === ''
            ) {
                $message = "Semua field wajib diisi!";
            } elseif (strlen($id_pesanan) > 4 || strlen($id_pelanggan) > 4) {
                $message = "Panjang ID melebihi batas kolom!";
            } elseif (!valid_tanggal($tanggal_pesanan) || !valid_tanggal($tanggal_selesai)) {
                $message = "Format tanggal tidak valid!";
            } elseif ($tanggal_selesai < $tanggal_pesanan) {
                $message = "Tanggal selesai tidak boleh lebih awal dari tanggal pesanan!";
            } else {
                $stmt = $koneksi->prepare(
                    "UPDATE tbl_pesanan_012 SET id_pelanggan = ?, tanggal_pesanan = ?, tanggal_selesai = ? WHERE id_pesanan = ?"
                );
                $stmt->bind_param("ssss", $id_pelanggan, $tanggal_pesanan, $tanggal_selesai, $id_pesanan);
                $stmt->execute();
                $stmt->close();

                header("Location: pesanan.php?success=2");
                exit();
            }
        }

        if ($aksi === 'delete') {
            $id_pesanan = trim($_POST['id_pesanan'] ?? '');

            $stmt = $koneksi->prepare(
                "DELETE FROM tbl_pesanan_012 WHERE id_pesanan = ?"
            );
            $stmt->bind_param("s", $id_pesanan);
            $stmt->execute();
            $stmt->close();

            header("Location: pesanan.php?success=3");
            exit();
        }
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() == 1062) {
            $message = "ID Pesanan sudah terdaftar!";
        } elseif ($e->getCode() == 1451) {
            $message = "Pesanan tidak dapat dihapus karena masih memiliki detail pesanan atau pembayaran.";
        } elseif ($e->getCode() == 1452) {
            $message = "Pelanggan yang dipilih tidak valid.";
        } else {
            error_log($e->getMessage());
            $message = "Operasi database gagal. Periksa koneksi dan struktur tabel.";
        }
    }
}

if (isset($_GET['edit'])) {
    $id_pesanan = trim($_GET['edit']);

    $stmt = $koneksi->prepare(
        "SELECT id_pesanan, id_pelanggan, tanggal_pesanan, tanggal_selesai FROM tbl_pesanan_012 WHERE id_pesanan = ?"
    );
    $stmt->bind_param("s", $id_pesanan);
    $stmt->execute();
    $result_edit = $stmt->get_result();
    $edit_pesanan = $result_edit->fetch_assoc();
    $stmt->close();

    if (!$edit_pesanan) {
        $message = "Data pesanan tidak ditemukan!";
    }
}

$result = $koneksi->query(
    "SELECT
        p.id_pesanan,
        p.id_pelanggan,
        pl.nama_pelanggan,
        p.tanggal_pesanan,
        p.tanggal_selesai,
        COALESCE(SUM(d.jumlah * d.tarif), 0) AS total_pesanan
     FROM tbl_pesanan_012 p
     LEFT JOIN tbl_pelanggan_012 pl ON p.id_pelanggan = pl.id_pelanggan
     LEFT JOIN tbl_detail_pesanan_012 d ON p.id_pesanan = d.id_pesanan
     GROUP BY p.id_pesanan, p.id_pelanggan, pl.nama_pelanggan, p.tanggal_pesanan, p.tanggal_selesai
     ORDER BY p.id_pesanan ASC"
);

$pesan_sukses = [
    '1' => 'Data pesanan berhasil ditambahkan!',
    '2' => 'Data pesanan berhasil diperbarui!',
    '3' => 'Data pesanan berhasil dihapus!'
];

$success = $_GET['success'] ?? '';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Pesanan - Bordir Kreatif</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
       href="https://fonts.googleapis.com/css2?family=Fredoka:wght@500;600;700&family=Nunito:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap"
       rel="stylesheet"/>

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
                <li><a href="pesanan.php" class="nav-link active">Data Pesanan</a></li>
                <li><a href="detail_pesanan.php">Detail Pesanan</a></li>
                <li><a href="pembayaran.php">Data Pembayaran</a></li>
            </ul>
        </nav>
    </header>

    <div class="sidebar">
        <h2>🧵 BORDIR</h2>
        <a href="index.php">🏠 Dashboard</a>
        <a href="kategori.php">🏷️ Data Kategori</a>
        <a href="layanan.php">🪡 Data Layanan</a>
        <a href="pelanggan.php">👤 Data Pelanggan</a>
        <a href="pesanan.php" class="active">🧾 Data Pesanan</a>
        <a href="detail_pesanan.php">📄 Detail Pesanan</a>
        <a href="pembayaran.php">💳 Data Pembayaran</a>
    </div>

    <div class="container">
        <h2>🧾 Data Pesanan</h2>

        <?php if ($message !== ''): ?>
            <div class="alert error">
                <?= aman($message); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($pesan_sukses[$success])): ?>
            <div class="alert success">
                <?= aman($pesan_sukses[$success]); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="pesanan.php">
            <h3>
                <?= $edit_pesanan ? "✏️ Edit Data Pesanan" : "➕ Tambah Data Pesanan"; ?>
            </h3>

            <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="aksi" value="<?= $edit_pesanan ? 'update' : 'create'; ?>">

            <label>ID Pesanan:</label>
            <input type="text"
                   name="id_pesanan"
                   maxlength="4"
                   placeholder="Contoh: PS01"
                   value="<?= aman($edit_pesanan['id_pesanan'] ?? ''); ?>"
                   <?= $edit_pesanan ? 'readonly' : ''; ?>
                   required>

            <label>Pelanggan:</label>
            <select name="id_pelanggan" required>
                <option value="">-- Pilih Pelanggan --</option>
                <?php foreach ($pelanggan_list as $pl): ?>
                    <?php $selected = (($edit_pesanan['id_pelanggan'] ?? '') === $pl['id_pelanggan']) ? 'selected' : ''; ?>
                    <option value="<?= aman($pl['id_pelanggan']); ?>" <?= $selected; ?>>
                        <?= aman($pl['id_pelanggan'] . ' - ' . $pl['nama_pelanggan']); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Tanggal Pesanan:</label>
            <input type="date"
                   name="tanggal_pesanan"
                   value="<?= aman($edit_pesanan['tanggal_pesanan'] ?? date('Y-m-d')); ?>"
                   required>

            <label>Tanggal Selesai:</label>
            <input type="date"
                   name="tanggal_selesai"
                   value="<?= aman($edit_pesanan['tanggal_selesai'] ?? date('Y-m-d')); ?>"
                   required>

            <button type="submit">
                <?= $edit_pesanan ? "💾 Update" : "✅ Tambah"; ?>
            </button>

            <?php if ($edit_pesanan): ?>
                <a href="pesanan.php" class="btn-cancel">Batal</a>
            <?php endif; ?>
        </form>

        <h3>📋 Daftar Pesanan</h3>

        <table>
            <thead>
                <tr>
                    <th>ID Pesanan</th>
                    <th>Pelanggan</th>
                    <th>Tanggal Pesanan</th>
                    <th>Tanggal Selesai</th>
                    <th>Total Pesanan</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>
            <?php if ($result && $result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <tr>
                        <td><?= aman($row['id_pesanan']); ?></td>
                        <td><?= aman(($row['nama_pelanggan'] ?? '-') . ' (' . $row['id_pelanggan'] . ')'); ?></td>
                        <td><?= aman($row['tanggal_pesanan']); ?></td>
                        <td><?= aman($row['tanggal_selesai']); ?></td>
                        <td>Rp <?= number_format((float)$row['total_pesanan'], 0, ',', '.'); ?></td>
                        <td>
                            <a href="detail_pesanan.php?id_pesanan=<?= urlencode($row['id_pesanan']); ?>" class="btn-edit">Detail</a>
                            <a href="pesanan.php?edit=<?= urlencode($row['id_pesanan']); ?>" class="btn-edit">Edit</a>
                            <form method="POST"
                                  action="pesanan.php"
                                  style="display:inline;"
                                  onsubmit="return confirm('Yakin ingin menghapus data pesanan ini?');">
                                <input type="hidden" name="csrf_token" value="<?= aman($_SESSION['csrf_token']); ?>">
                                <input type="hidden" name="aksi" value="delete">
                                <input type="hidden" name="id_pesanan" value="<?= aman($row['id_pesanan']); ?>">
                                <button type="submit" class="btn-delete">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" style="text-align:center;">Belum ada data pesanan.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>

        <a href="index.php" class="btn-back">⬅️ Kembali ke Dashboard</a>
    </div>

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