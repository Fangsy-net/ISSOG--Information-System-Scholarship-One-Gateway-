<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../includes/helpers.php";
require_once __DIR__ . "/../../includes/layout.php";

require_role('admin', '../..');

$filter_scholarship = isset($_GET['id_scholarship']) ? (int) $_GET['id_scholarship'] : 0;
$filter_keputusan = $_GET['keputusan'] ?? 'all';
$search_q = trim($_GET['q'] ?? '');

// Rekapitulasi per program beasiswa
$sql_rekap = "SELECT
                s.id_scholarship,
                s.nama_beasiswa,
                s.penyelenggara,
                s.kuota,
                s.status,
                COUNT(a.id_application) AS total_pendaftar,
                SUM(CASE WHEN a.status = 'draft' THEN 1 ELSE 0 END) AS jml_draft,
                SUM(CASE WHEN a.status = 'submitted' THEN 1 ELSE 0 END) AS jml_submitted,
                SUM(CASE WHEN a.status = 'revision' THEN 1 ELSE 0 END) AS jml_revision,
                SUM(CASE WHEN a.status = 'verified' THEN 1 ELSE 0 END) AS jml_verified,
                SUM(CASE WHEN a.status = 'assessed' THEN 1 ELSE 0 END) AS jml_assessed,
                SUM(CASE WHEN a.status = 'rejected' THEN 1 ELSE 0 END) AS jml_rejected,
                SUM(CASE WHEN sr.keputusan = 'diterima' THEN 1 ELSE 0 END) AS jml_diterima,
                SUM(CASE WHEN sr.keputusan = 'ditolak' THEN 1 ELSE 0 END) AS jml_ditolak
              FROM scholarships s
              LEFT JOIN applications a ON a.id_scholarship = s.id_scholarship
              LEFT JOIN selection_results sr ON sr.id_application = a.id_application
              GROUP BY s.id_scholarship
              ORDER BY s.id_scholarship DESC";
$rekap_res = mysqli_query($conn, $sql_rekap);
$rekap_list = [];
while ($r = mysqli_fetch_assoc($rekap_res)) {
    $rekap_list[] = $r;
}

// Query detail laporan pendaftar & hasil seleksi
$where = [];
$types = "";
$params = [];

if ($filter_scholarship > 0) {
    $where[] = "a.id_scholarship = ?";
    $types .= "i";
    $params[] = $filter_scholarship;
}
if (in_array($filter_keputusan, ['diterima', 'ditolak', 'pending'], true)) {
    $where[] = "sr.keputusan = ?";
    $types .= "s";
    $params[] = $filter_keputusan;
}
if ($search_q !== '') {
    $where[] = "(u.nama LIKE ? OR ap.nim LIKE ? OR ap.program_studi LIKE ? OR s.nama_beasiswa LIKE ?)";
    $like = '%' . $search_q . '%';
    $types .= "ssss";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql_detail = "SELECT
                    a.id_application,
                    a.tanggal_daftar,
                    a.status AS status_berkas,
                    s.nama_beasiswa,
                    u.nama,
                    u.email,
                    ap.nim,
                    ap.program_studi,
                    ap.nama_universitas,
                    ap.semester,
                    ap.ipk,
                    sr.nilai_preferensi,
                    sr.peringkat,
                    sr.keputusan
               FROM applications a
               JOIN applicants ap ON a.id_applicant = ap.id_applicant
               JOIN users u ON ap.id_user = u.id_user
               JOIN scholarships s ON a.id_scholarship = s.id_scholarship
               LEFT JOIN selection_results sr ON sr.id_application = a.id_application";
if (!empty($where)) {
    $sql_detail .= " WHERE " . implode(" AND ", $where);
}
$sql_detail .= " ORDER BY s.id_scholarship DESC, COALESCE(sr.peringkat, 999999) ASC, a.id_application DESC";

$stmt = mysqli_prepare($conn, $sql_detail);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$res_detail = mysqli_stmt_get_result($stmt);
$detail_list = [];
while ($row = mysqli_fetch_assoc($res_detail)) {
    $detail_list[] = $row;
}
mysqli_stmt_close($stmt);

// Export CSV jika diminta
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan_beasiswa_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    // UTF-8 BOM agar terbaca rapi di Excel
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'No', 'Program Beasiswa', 'Nama Mahasiswa', 'NIM', 'Email',
        'Universitas', 'Program Studi', 'Semester', 'IPK',
        'Tanggal Daftar', 'Status Berkas', 'Nilai Preferensi', 'Peringkat', 'Keputusan'
    ]);
    $no = 1;
    foreach ($detail_list as $d) {
        fputcsv($out, [
            $no++,
            $d['nama_beasiswa'],
            $d['nama'],
            $d['nim'],
            $d['email'],
            $d['nama_universitas'],
            $d['program_studi'],
            $d['semester'],
            number_format((float) $d['ipk'], 2, '.', ''),
            $d['tanggal_daftar'],
            label_status($d['status_berkas']),
            $d['nilai_preferensi'] !== null ? number_format((float) $d['nilai_preferensi'], 4, '.', '') : '-',
            $d['peringkat'] !== null ? $d['peringkat'] : '-',
            $d['keputusan'] ? label_status($d['keputusan']) : 'Belum Ada',
        ]);
    }
    fclose($out);
    exit;
}

render_header('Laporan & Rekapitulasi Data', 'admin', 'laporan', '../..');
?>

<div class="card">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="h4 fw-bold mb-1">Laporan &amp; Rekapitulasi Beasiswa</h2>
            <p class="muted mb-0">Ringkasan jumlah pendaftar, status verifikasi, serta laporan hasil seleksi yang siap cetak atau ekspor CSV.</p>
        </div>
        <div class="inline-actions no-print">
            <button type="button" class="btn btn-secondary" onclick="window.print()">Cetak Laporan</button>
            <a class="btn btn-success"
               href="?export=csv&id_scholarship=<?= $filter_scholarship ?>&keputusan=<?= urlencode($filter_keputusan) ?>&q=<?= urlencode($search_q) ?>">
                Export CSV
            </a>
        </div>
    </div>
</div>

<div class="card">
    <h3 class="h5 fw-bold mb-3">1. Rekapitulasi per Program Beasiswa</h3>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Program Beasiswa</th>
                    <th>Status</th>
                    <th>Kuota</th>
                    <th>Total Pendaftar</th>
                    <th>Diajukan / Revisi</th>
                    <th>Terverifikasi / Dinilai</th>
                    <th>Diterima</th>
                    <th>Ditolak</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rekap_list)): ?>
                    <tr><td colspan="8" class="muted">Belum ada program beasiswa.</td></tr>
                <?php else: ?>
                    <?php foreach ($rekap_list as $rk): ?>
                        <tr>
                            <td>
                                <strong><?= e($rk['nama_beasiswa']) ?></strong>
                                <div class="muted"><?= e($rk['penyelenggara']) ?></div>
                            </td>
                            <td><span class="badge <?= badge_class($rk['status']) ?>"><?= e(label_status($rk['status'])) ?></span></td>
                            <td><?= (int) $rk['kuota'] ?></td>
                            <td><strong><?= (int) $rk['total_pendaftar'] ?></strong></td>
                            <td><?= (int) $rk['jml_submitted'] + (int) $rk['jml_revision'] ?></td>
                            <td><?= (int) $rk['jml_verified'] + (int) $rk['jml_assessed'] ?></td>
                            <td><span class="badge badge-success"><?= (int) $rk['jml_diterima'] ?></span></td>
                            <td><span class="badge badge-danger"><?= (int) $rk['jml_ditolak'] + (int) $rk['jml_rejected'] ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h3 class="h5 fw-bold mb-0">2. Detail Data Pendaftar &amp; Hasil Seleksi (<?= count($detail_list) ?>)</h3>
        <form method="GET" class="inline-actions no-print">
            <input type="search" name="q" value="<?= e($search_q) ?>"
                   placeholder="Cari nama, NIM, prodi..." style="width:200px;">
            <select name="id_scholarship" style="width:auto;">
                <option value="0">Semua Beasiswa</option>
                <?php foreach ($rekap_list as $b): ?>
                    <option value="<?= (int) $b['id_scholarship'] ?>"
                        <?= $filter_scholarship === (int) $b['id_scholarship'] ? 'selected' : '' ?>>
                        <?= e($b['nama_beasiswa']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="keputusan" style="width:auto;">
                <option value="all" <?= $filter_keputusan === 'all' ? 'selected' : '' ?>>Semua Keputusan</option>
                <option value="diterima" <?= $filter_keputusan === 'diterima' ? 'selected' : '' ?>>Diterima</option>
                <option value="ditolak" <?= $filter_keputusan === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                <option value="pending" <?= $filter_keputusan === 'pending' ? 'selected' : '' ?>>Menunggu</option>
            </select>
            <button class="btn btn-sm" type="submit">Filter</button>
            <?php if ($search_q !== '' || $filter_scholarship > 0 || $filter_keputusan !== 'all'): ?>
                <a class="btn btn-sm btn-secondary" href="index.php">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Beasiswa</th>
                    <th>Nama / NIM</th>
                    <th>Prodi &amp; Kampus</th>
                    <th>IPK</th>
                    <th>Status Berkas</th>
                    <th>Nilai SAW</th>
                    <th>Peringkat</th>
                    <th>Keputusan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($detail_list)): ?>
                    <tr><td colspan="9" class="muted">Tidak ada data yang sesuai filter/pencarian.</td></tr>
                <?php else: ?>
                    <?php $no = 1; ?>
                    <?php foreach ($detail_list as $d): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= e($d['nama_beasiswa']) ?></td>
                            <td>
                                <strong><?= e($d['nama']) ?></strong>
                                <div class="muted">NIM: <?= e($d['nim']) ?></div>
                            </td>
                            <td>
                                <?= e($d['program_studi']) ?> (Smt <?= (int) $d['semester'] ?>)
                                <div class="muted"><?= e($d['nama_universitas']) ?></div>
                            </td>
                            <td><?= e(number_format((float) $d['ipk'], 2)) ?></td>
                            <td>
                                <span class="badge <?= badge_class($d['status_berkas']) ?>">
                                    <?= e(label_status($d['status_berkas'])) ?>
                                </span>
                            </td>
                            <td><?= $d['nilai_preferensi'] !== null ? e(number_format((float) $d['nilai_preferensi'], 4)) : '-' ?></td>
                            <td><?= $d['peringkat'] !== null ? '#' . (int) $d['peringkat'] : '-' ?></td>
                            <td>
                                <?php if ($d['keputusan']): ?>
                                    <span class="badge <?= badge_class($d['keputusan']) ?>">
                                        <?= e(label_status($d['keputusan'])) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="muted">Belum ada</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php render_footer(); ?>
