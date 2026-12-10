<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../includes/helpers.php";
require_once __DIR__ . "/../../includes/layout.php";

require_role('admin', '../..');

$selected_scholarship = isset($_GET['id_scholarship']) ? (int) $_GET['id_scholarship'] : 0;

// Daftar beasiswa
$beasiswa_list = [];
$scholarship_map = [];
$res_b = mysqli_query($conn, "SELECT * FROM scholarships ORDER BY id_scholarship DESC");
while ($b = mysqli_fetch_assoc($res_b)) {
    $beasiswa_list[] = $b;
    $scholarship_map[(int) $b['id_scholarship']] = $b;
}
if ($selected_scholarship === 0 && !empty($beasiswa_list)) {
    $selected_scholarship = (int) $beasiswa_list[0]['id_scholarship'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Permintaan tidak valid. Silakan coba lagi.');
        redirect('index.php?id_scholarship=' . $selected_scholarship);
    }

    $action = $_POST['action'] ?? '';
    $id_scholarship = (int) ($_POST['id_scholarship'] ?? $selected_scholarship);

    if ($action === 'save_scores') {
        $scores = $_POST['scores'] ?? [];
        if (empty($scores) || !is_array($scores)) {
            set_flash('error', 'Tidak ada data nilai yang dikirim.');
            redirect('index.php?id_scholarship=' . $id_scholarship);
        }

        mysqli_begin_transaction($conn);
        try {
            $stmt_upsert = mysqli_prepare(
                $conn,
                "INSERT INTO assessment_scores (id_application, id_scholarship_criteria, nilai)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)"
            );

            foreach ($scores as $id_app => $crit_values) {
                $id_app_int = (int) $id_app;
                if (!is_array($crit_values)) {
                    continue;
                }
                foreach ($crit_values as $id_sc => $val) {
                    if ($val === '' || !is_numeric($val)) {
                        continue;
                    }
                    $id_sc_int = (int) $id_sc;
                    $nilai = (float) $val;
                    mysqli_stmt_bind_param($stmt_upsert, "iid", $id_app_int, $id_sc_int, $nilai);
                    mysqli_stmt_execute($stmt_upsert);
                }
            }
            mysqli_stmt_close($stmt_upsert);
            mysqli_commit($conn);
            set_flash('success', 'Nilai penilaian pendaftar berhasil disimpan.');
        } catch (mysqli_sql_exception $e) {
            mysqli_rollback($conn);
            set_flash('error', 'Gagal menyimpan nilai penilaian.');
        }
        redirect('index.php?id_scholarship=' . $id_scholarship);
    }

    if ($action === 'calculate_saw') {
        $scholarship = $scholarship_map[$id_scholarship] ?? null;
        if (!$scholarship) {
            set_flash('error', 'Beasiswa tidak ditemukan.');
            redirect('index.php');
        }

        // Ambil kriteria beasiswa
        $stmt_c = mysqli_prepare(
            $conn,
            "SELECT id_scholarship_criteria, bobot, atribut
             FROM scholarship_criteria
             WHERE id_scholarship = ?
             ORDER BY urutan ASC, id_scholarship_criteria ASC"
        );
        mysqli_stmt_bind_param($stmt_c, "i", $id_scholarship);
        mysqli_stmt_execute($stmt_c);
        $res_c = mysqli_stmt_get_result($stmt_c);
        $criteria = [];
        $total_bobot = 0.0;
        while ($c = mysqli_fetch_assoc($res_c)) {
            $criteria[] = $c;
            $total_bobot += (float) $c['bobot'];
        }
        mysqli_stmt_close($stmt_c);

        if (empty($criteria) || $total_bobot <= 0) {
            set_flash('error', 'Atur kriteria & bobot penilaian untuk beasiswa ini terlebih dahulu.');
            redirect('index.php?id_scholarship=' . $id_scholarship);
        }

        // Ambil pendaftar yang verified / assessed
        $stmt_a = mysqli_prepare(
            $conn,
            "SELECT a.id_application, ap.ipk
             FROM applications a
             JOIN applicants ap ON a.id_applicant = ap.id_applicant
             WHERE a.id_scholarship = ? AND a.status IN ('verified', 'assessed')"
        );
        mysqli_stmt_bind_param($stmt_a, "i", $id_scholarship);
        mysqli_stmt_execute($stmt_a);
        $res_a = mysqli_stmt_get_result($stmt_a);
        $apps = [];
        while ($a = mysqli_fetch_assoc($res_a)) {
            $apps[(int) $a['id_application']] = (float) $a['ipk'];
        }
        mysqli_stmt_close($stmt_a);

        if (empty($apps)) {
            set_flash('error', 'Belum ada pendaftar berstatus Terverifikasi untuk dinilai.');
            redirect('index.php?id_scholarship=' . $id_scholarship);
        }

        // Ambil semua nilai assessment_scores
        $app_ids = array_keys($apps);
        $placeholders = implode(',', array_fill(0, count($app_ids), '?'));
        $types = str_repeat('i', count($app_ids));
        $stmt_s = mysqli_prepare(
            $conn,
            "SELECT id_application, id_scholarship_criteria, nilai
             FROM assessment_scores
             WHERE id_application IN ($placeholders)"
        );
        mysqli_stmt_bind_param($stmt_s, $types, ...$app_ids);
        mysqli_stmt_execute($stmt_s);
        $res_s = mysqli_stmt_get_result($stmt_s);
        $matrix = [];
        while ($s = mysqli_fetch_assoc($res_s)) {
            $matrix[(int) $s['id_application']][(int) $s['id_scholarship_criteria']] = (float) $s['nilai'];
        }
        mysqli_stmt_close($stmt_s);

        // Pastikan seluruh nilai lengkap
        foreach ($app_ids as $aid) {
            foreach ($criteria as $c) {
                $scid = (int) $c['id_scholarship_criteria'];
                if (!isset($matrix[$aid][$scid])) {
                    set_flash('error', 'Semua pendaftar terverifikasi harus memiliki nilai lengkap untuk setiap kriteria sebelum perhitungan SAW dijalankan.');
                    redirect('index.php?id_scholarship=' . $id_scholarship);
                }
            }
        }

        // Cari max/min per kriteria
        $extrema = [];
        foreach ($criteria as $c) {
            $scid = (int) $c['id_scholarship_criteria'];
            $vals = [];
            foreach ($app_ids as $aid) {
                $vals[] = $matrix[$aid][$scid];
            }
            $extrema[$scid] = [
                'max' => max($vals),
                'min' => min($vals),
            ];
        }

        // Hitung nilai preferensi SAW
        $results = [];
        foreach ($app_ids as $aid) {
            $pref = 0.0;
            foreach ($criteria as $c) {
                $scid = (int) $c['id_scholarship_criteria'];
                $w = ((float) $c['bobot']) / $total_bobot;
                $x = $matrix[$aid][$scid];

                if ($c['atribut'] === 'benefit') {
                    $max_val = $extrema[$scid]['max'];
                    $r = ($max_val > 0) ? ($x / $max_val) : 0.0;
                } else {
                    $min_val = $extrema[$scid]['min'];
                    $r = ($x > 0) ? ($min_val / $x) : 0.0;
                }
                $pref += $w * $r;
            }
            $results[] = [
                'id_application' => $aid,
                'nilai_preferensi' => $pref,
                'ipk' => $apps[$aid],
            ];
        }

        // Urutkan descending berdasarkan nilai preferensi, lalu IPK, lalu id_application
        usort($results, function ($a, $b) {
            if (abs($b['nilai_preferensi'] - $a['nilai_preferensi']) > 1e-9) {
                return $b['nilai_preferensi'] <=> $a['nilai_preferensi'];
            }
            if (abs($b['ipk'] - $a['ipk']) > 1e-9) {
                return $b['ipk'] <=> $a['ipk'];
            }
            return $a['id_application'] <=> $b['id_application'];
        });

        $kuota = (int) $scholarship['kuota'];

        mysqli_begin_transaction($conn);
        try {
            $stmt_res = mysqli_prepare(
                $conn,
                "INSERT INTO selection_results (id_application, nilai_preferensi, peringkat, keputusan, tanggal_hasil)
                 VALUES (?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE
                    nilai_preferensi = VALUES(nilai_preferensi),
                    peringkat = VALUES(peringkat),
                    keputusan = VALUES(keputusan),
                    tanggal_hasil = NOW()"
            );
            $stmt_app = mysqli_prepare(
                $conn,
                "UPDATE applications SET status = 'assessed' WHERE id_application = ?"
            );

            $rank = 1;
            foreach ($results as $res) {
                $keputusan = ($rank <= $kuota) ? 'diterima' : 'ditolak';
                $aid = $res['id_application'];
                $pref = round($res['nilai_preferensi'], 6);

                mysqli_stmt_bind_param($stmt_res, "idis", $aid, $pref, $rank, $keputusan);
                mysqli_stmt_execute($stmt_res);

                mysqli_stmt_bind_param($stmt_app, "i", $aid);
                mysqli_stmt_execute($stmt_app);

                $rank++;
            }

            mysqli_stmt_close($stmt_res);
            mysqli_stmt_close($stmt_app);
            mysqli_commit($conn);

            set_flash('success', 'Perhitungan seleksi metode SAW selesai dan peringkat berhasil disimpan.');
        } catch (mysqli_sql_exception $e) {
            mysqli_rollback($conn);
            set_flash('error', 'Gagal menyimpan hasil seleksi.');
        }

        redirect('index.php?id_scholarship=' . $id_scholarship);
    }

    if ($action === 'update_decision') {
        $id_result = (int) ($_POST['id_result'] ?? 0);
        $keputusan = $_POST['keputusan'] ?? '';
        if (!in_array($keputusan, ['pending', 'diterima', 'ditolak'], true)) {
            set_flash('error', 'Keputusan tidak valid.');
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE selection_results SET keputusan = ? WHERE id_result = ?");
            mysqli_stmt_bind_param($stmt, "si", $keputusan, $id_result);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            set_flash('success', 'Keputusan seleksi berhasil diperbarui.');
        }
        redirect('index.php?id_scholarship=' . $id_scholarship);
    }
}

// Ambil kriteria untuk beasiswa terpilih
$criteria_list = [];
if ($selected_scholarship > 0) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT sc.*, c.nama_kriteria
         FROM scholarship_criteria sc
         JOIN criteria c ON sc.id_criteria = c.id_criteria
         WHERE sc.id_scholarship = ?
         ORDER BY sc.urutan ASC, sc.id_scholarship_criteria ASC"
    );
    mysqli_stmt_bind_param($stmt, "i", $selected_scholarship);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($c = mysqli_fetch_assoc($res)) {
        $criteria_list[] = $c;
    }
    mysqli_stmt_close($stmt);
}

// Ambil pendaftar terverifikasi / dinilai
$applicants_list = [];
$existing_scores = [];
if ($selected_scholarship > 0) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT a.id_application, a.status, u.nama, ap.nim, ap.ipk, ap.semester
         FROM applications a
         JOIN applicants ap ON a.id_applicant = ap.id_applicant
         JOIN users u ON ap.id_user = u.id_user
         WHERE a.id_scholarship = ? AND a.status IN ('verified', 'assessed')
         ORDER BY a.id_application ASC"
    );
    mysqli_stmt_bind_param($stmt, "i", $selected_scholarship);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $applicants_list[] = $row;
    }
    mysqli_stmt_close($stmt);

    if (!empty($applicants_list)) {
        $ids = array_column($applicants_list, 'id_application');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $stmt = mysqli_prepare($conn, "SELECT id_application, id_scholarship_criteria, nilai FROM assessment_scores WHERE id_application IN ($ph)");
        mysqli_stmt_bind_param($stmt, $types, ...$ids);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($s = mysqli_fetch_assoc($res)) {
            $existing_scores[(int) $s['id_application']][(int) $s['id_scholarship_criteria']] = $s['nilai'];
        }
        mysqli_stmt_close($stmt);
    }
}

// Ambil hasil seleksi
$selection_results = [];
if ($selected_scholarship > 0) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT sr.*, u.nama, ap.nim, ap.ipk
         FROM selection_results sr
         JOIN applications a ON sr.id_application = a.id_application
         JOIN applicants ap ON a.id_applicant = ap.id_applicant
         JOIN users u ON ap.id_user = u.id_user
         WHERE a.id_scholarship = ?
         ORDER BY sr.peringkat ASC"
    );
    mysqli_stmt_bind_param($stmt, "i", $selected_scholarship);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $selection_results[] = $r;
    }
    mysqli_stmt_close($stmt);
}

render_header('Penilaian & Seleksi Beasiswa', 'admin', 'seleksi', '../..');
?>

<div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h2 style="margin-bottom:4px;">Penilaian & Seleksi Pendaftar (SAW)</h2>
            <p class="muted" style="margin:0;">Input nilai tiap kriteria untuk pendaftar berstatus <strong>Terverifikasi</strong>, lalu hitung peringkat dan keputusan seleksi.</p>
        </div>
        <form method="GET" class="inline-actions">
            <select name="id_scholarship" onchange="this.form.submit()" style="width:auto; min-width:220px;">
                <?php if (empty($beasiswa_list)): ?>
                    <option value="0">Belum ada beasiswa</option>
                <?php else: ?>
                    <?php foreach ($beasiswa_list as $b): ?>
                        <option value="<?= (int) $b['id_scholarship'] ?>"
                            <?= $selected_scholarship === (int) $b['id_scholarship'] ? 'selected' : '' ?>>
                            <?= e($b['nama_beasiswa']) ?> (Kuota: <?= (int) $b['kuota'] ?>)
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </form>
    </div>
</div>

<?php if ($selected_scholarship > 0): ?>
    <div class="card">
        <h3>1. Input Nilai Pendaftar</h3>

        <?php if (empty($criteria_list)): ?>
            <div class="alert alert-warning">
                Belum ada kriteria penilaian untuk beasiswa ini. <a href="../kriteria/index.php?id_scholarship=<?= $selected_scholarship ?>">Atur kriteria & bobot di sini</a>.
            </div>
        <?php elseif (empty($applicants_list)): ?>
            <p class="muted">Belum ada pendaftar berstatus <strong>Terverifikasi</strong> pada program beasiswa ini. Verifikasi berkas terlebih dahulu di halaman <a href="../verifikasi/index.php?id_scholarship=<?= $selected_scholarship ?>">Verifikasi</a>.</p>
        <?php else: ?>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_scores">
                <input type="hidden" name="id_scholarship" value="<?= $selected_scholarship ?>">

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Pendaftar</th>
                                <?php foreach ($criteria_list as $c): ?>
                                    <th>
                                        <?= e($c['nama_kriteria']) ?>
                                        <div class="muted" style="font-weight:400;">
                                            <?= e(ucfirst($c['atribut'])) ?> | Bobot <?= e(number_format((float) $c['bobot'], 2)) ?>
                                        </div>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($applicants_list as $app): ?>
                                <?php $aid = (int) $app['id_application']; ?>
                                <tr>
                                    <td>
                                        <strong><?= e($app['nama']) ?></strong>
                                        <div class="muted">NIM: <?= e($app['nim']) ?> | IPK: <?= e(number_format((float) $app['ipk'], 2)) ?> | Smt: <?= (int) $app['semester'] ?></div>
                                    </td>
                                    <?php foreach ($criteria_list as $c): ?>
                                        <?php
                                        $scid = (int) $c['id_scholarship_criteria'];
                                        $val = $existing_scores[$aid][$scid] ?? null;
                                        if ($val === null) {
                                            $cname = strtolower(trim($c['nama_kriteria']));
                                            if ($cname === 'ipk') {
                                                $val = $app['ipk'];
                                            } elseif ($cname === 'semester') {
                                                $val = $app['semester'];
                                            }
                                        }
                                        ?>
                                        <td>
                                            <input type="number" step="0.0001" min="0"
                                                   name="scores[<?= $aid ?>][<?= $scid ?>]"
                                                   value="<?= $val !== null ? e((float) $val) : '' ?>"
                                                   required style="min-width:110px;">
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="inline-actions" style="margin-top:14px;">
                    <button class="btn" type="submit">Simpan Nilai Pendaftar</button>
                </div>
            </form>

            <form method="POST" style="margin-top:12px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="calculate_saw">
                <input type="hidden" name="id_scholarship" value="<?= $selected_scholarship ?>">
                <button class="btn btn-success" type="submit"
                        onclick="return confirm('Hitung peringkat SAW sekarang? Pastikan seluruh nilai sudah disimpan.');">
                    Hitung Peringkat & Hasil Seleksi (SAW)
                </button>
            </form>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h3 class="mb-0">2. Hasil Seleksi & Peringkat</h3>
            <?php if (!empty($selection_results)): ?>
                <input type="search" data-table-search="#selection-results-table"
                       placeholder="Cari mahasiswa / NIM / keputusan..." style="max-width:260px;">
            <?php endif; ?>
        </div>
        <?php if (empty($selection_results)): ?>
            <p class="muted">Belum ada hasil perhitungan seleksi untuk program beasiswa ini.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table id="selection-results-table">
                    <thead>
                        <tr>
                            <th>Peringkat</th>
                            <th>Nama Mahasiswa</th>
                            <th>NIM</th>
                            <th>IPK</th>
                            <th>Nilai Preferensi</th>
                            <th>Keputusan</th>
                            <th>Ubah Keputusan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($selection_results as $sr): ?>
                            <tr>
                                <td><strong>#<?= (int) $sr['peringkat'] ?></strong></td>
                                <td><?= e($sr['nama']) ?></td>
                                <td><?= e($sr['nim']) ?></td>
                                <td><?= e(number_format((float) $sr['ipk'], 2)) ?></td>
                                <td><?= e(number_format((float) $sr['nilai_preferensi'], 4)) ?></td>
                                <td>
                                    <span class="badge <?= badge_class($sr['keputusan']) ?>">
                                        <?= e(label_status($sr['keputusan'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <form method="POST" class="inline-actions">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_decision">
                                        <input type="hidden" name="id_scholarship" value="<?= $selected_scholarship ?>">
                                        <input type="hidden" name="id_result" value="<?= (int) $sr['id_result'] ?>">
                                        <select name="keputusan" style="width:auto;">
                                            <option value="diterima" <?= $sr['keputusan'] === 'diterima' ? 'selected' : '' ?>>Diterima</option>
                                            <option value="ditolak" <?= $sr['keputusan'] === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                                            <option value="pending" <?= $sr['keputusan'] === 'pending' ? 'selected' : '' ?>>Menunggu</option>
                                        </select>
                                        <button class="btn btn-sm btn-secondary" type="submit">Simpan</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php render_footer(); ?>
