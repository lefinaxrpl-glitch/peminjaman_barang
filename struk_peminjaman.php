
<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;
use Picqer\Barcode\BarcodeGeneratorPNG;

if (!isset($_SESSION['id_user'])) {
    header('Location: login.php');
    exit;
}

$id = (int)($_GET['id'] ?? 0);
$idUser = (int)$_SESSION['id_user'];
$role = $_SESSION['role'] ?? '';

$stmt = $pdo->prepare("
    SELECT
        p.*,
        u.nama_lengkap,
        u.username,
        b.nama_barang,
        b.kode_barang
    FROM peminjaman p
    JOIN users u ON p.id_user = u.id_user
    JOIN barang b ON p.id_barang = b.id_barang
    WHERE p.id_peminjaman = ?
    AND (? IN ('admin', 'petugas') OR p.id_user = ?)
");

$stmt->execute([$id, $role, $idUser]);
$data = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$data) {
    exit('Data peminjaman tidak ditemukan atau tidak memiliki akses.');
}

function aman($nilai) {
    return htmlspecialchars((string)($nilai ?? '-'), ENT_QUOTES, 'UTF-8');
}

// Membuat kode barcode transaksi
$kodeTransaksi = 'PJM-' . str_pad(
    (string)$data['id_peminjaman'],
    6,
    '0',
    STR_PAD_LEFT
);

// Membuat gambar barcode PNG
$generator = new BarcodeGeneratorPNG();

$barcode = $generator->getBarcode(
    $kodeTransaksi,
    $generator::TYPE_CODE_128,
    2,
    65
);

$barcodeBase64 = base64_encode($barcode);

$status = ucfirst($data['status']);

$options = new Options();
$options->set('isRemoteEnabled', false);

$dompdf = new Dompdf($options);

$html = '
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
    @page {
        margin: 5mm;
    }

    body {
        font-family: DejaVu Sans, sans-serif;
        font-size: 10px;
        color: #222;
    }

    .center {
        text-align: center;
    }

    h2 {
        font-size: 17px;
        margin: 0;
    }

    .garis {
        border-top: 1px dashed #333;
        margin: 10px 0;
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    td {
        padding: 4px 0;
        vertical-align: top;
    }

    td:first-child {
        width: 42%;
    }

    .status {
        font-weight: bold;
        text-align: center;
        margin-top: 10px;
        padding: 7px;
        border: 1px solid #333;
    }

    .barcode {
        text-align: center;
        margin-top: 12px;
    }

    .barcode img {
        width: 180px;
        height: 55px;
    }

    .kode {
        font-size: 11px;
        font-weight: bold;
        letter-spacing: 1px;
        margin-top: 4px;
    }

    .footer {
        margin-top: 12px;
        text-align: center;
        font-size: 9px;
    }
</style>
</head>

<body>

<div class="center">
    <h2>PINJAMKU</h2>
    <p>SISTEM PEMINJAMAN BARANG</p>
    <p>STRUK PEMINJAMAN</p>
</div>

<div class="garis"></div>

<table>
<tr>
    <td>No. Peminjaman</td>
    <td>: #' . (int)$data['id_peminjaman'] . '</td>
</tr>
<tr>
    <td>Tanggal Pengajuan</td>
    <td>: ' . aman($data['tgl_pengajuan']) . '</td>
</tr>
<tr>
    <td>Nama Peminjam</td>
    <td>: ' . aman($data['nama_lengkap']) . '</td>
</tr>
<tr>
    <td>Username</td>
    <td>: ' . aman($data['username']) . '</td>
</tr>
</table>

<div class="garis"></div>

<strong>DETAIL BARANG</strong>

<table>
<tr>
    <td>Nama Barang</td>
    <td>: ' . aman($data['nama_barang']) . '</td>
</tr>
<tr>
    <td>Kode Barang</td>
    <td>: ' . aman($data['kode_barang']) . '</td>
</tr>
<tr>
    <td>Jumlah</td>
    <td>: ' . (int)$data['jumlah'] . ' unit</td>
</tr>
<tr>
    <td>Tanggal Pinjam</td>
    <td>: ' . aman($data['tgl_pinjam']) . '</td>
</tr>
<tr>
    <td>Rencana Kembali</td>
    <td>: ' . aman($data['tgl_kembali_rencana']) . '</td>
</tr>
</table>

<div class="status">
    STATUS: ' . aman($status) . '
</div>

<div class="garis"></div>

<div class="barcode">
    <p><strong>BARCODE TRANSAKSI</strong></p>
    <img src="data:image/png;base64,' . $barcodeBase64 . '">
    <div class="kode">' . aman($kodeTransaksi) . '</div>
</div>

<div class="footer">
    <p>Simpan struk ini sebagai bukti pengajuan peminjaman.</p>
    <p>Terima kasih telah menggunakan PinjamKu.</p>
</div>

</body>
</html>';

$dompdf->loadHtml($html);
$dompdf->setPaper([0, 0, 226.77, 550]);
$dompdf->render();

$dompdf->stream(
    'struk-peminjaman-' . $id . '.pdf',
    ['Attachment' => false]
);

exit;
