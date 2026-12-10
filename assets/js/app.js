document.addEventListener("DOMContentLoaded", function () {
    // 1. Toggle visibility password
    document.querySelectorAll(".toggle-password").forEach(function (btn) {
        btn.addEventListener("click", function () {
            var targetId = btn.getAttribute("data-target");
            var input = document.getElementById(targetId);
            if (!input) return;
            if (input.type === "password") {
                input.type = "text";
                btn.textContent = "Sembunyikan";
            } else {
                input.type = "password";
                btn.textContent = "Lihat";
            }
        });
    });

    // 2. Validasi kesamaan password secara langsung
    var passInput = document.getElementById("password");
    var confirmInput = document.getElementById("konfirmasi");
    var matchHint = document.getElementById("password-match-hint");

    function checkPasswordMatch() {
        if (!passInput || !confirmInput || !matchHint) return;
        if (confirmInput.value === "") {
            matchHint.textContent = "";
            return;
        }
        if (passInput.value === confirmInput.value) {
            matchHint.textContent = "Password cocok.";
            matchHint.style.color = "#15803d";
        } else {
            matchHint.textContent = "Konfirmasi password belum cocok.";
            matchHint.style.color = "#b91c1c";
        }
    }

    if (passInput && confirmInput) {
        passInput.addEventListener("input", checkPasswordMatch);
        confirmInput.addEventListener("input", checkPasswordMatch);
    }

    // 3. Validasi ukuran file unggahan (maks. 2 MB) sebelum submit
    document.querySelectorAll('input[type="file"][name="dokumen"]').forEach(function (fileInput) {
        fileInput.addEventListener("change", function () {
            var file = fileInput.files && fileInput.files[0];
            if (file && file.size > 2 * 1024 * 1024) {
                alert("Ukuran file melebihi batas maksimal 2 MB. Silakan pilih file yang lebih kecil.");
                fileInput.value = "";
            }
        });
    });

    // 4. Pencarian cepat tabel di sisi klien (jika ada input[data-table-search])
    document.querySelectorAll("[data-table-search]").forEach(function (searchInput) {
        var tableSelector = searchInput.getAttribute("data-table-search");
        var table = document.querySelector(tableSelector);
        if (!table) return;

        searchInput.addEventListener("input", function () {
            var keyword = searchInput.value.trim().toLowerCase();
            var rows = table.querySelectorAll("tbody tr");
            rows.forEach(function (row) {
                var text = row.textContent.toLowerCase();
                row.style.display = text.indexOf(keyword) !== -1 ? "" : "none";
            });
        });
    });

    // 5. Auto-hide flash alert setelah 6 detik
    document.querySelectorAll(".alert-auto-dismiss").forEach(function (alertEl) {
        setTimeout(function () {
            alertEl.style.transition = "opacity 0.4s ease";
            alertEl.style.opacity = "0";
            setTimeout(function () {
                alertEl.remove();
            }, 400);
        }, 6000);
    });
});
