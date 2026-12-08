<footer id="kontak">
    <div class="wrap">
        <div class="grid">
            <div>
                <h3>Lembah Raras Glamping</h3>
                <p>Menginap nyaman di tengah alam, tanpa ribet.</p>
            </div>
            <div>
                <h3>Kontak</h3>
                <p>📞 0812-0000-0000<br>✉️ halo@lembahraras.test</p>
            </div>
            <div>
                <h3>Menu</h3>
                <p><a href="unit.php">Daftar Unit</a><br><a href="artikel.php">Artikel</a><br><a href="status.php">Cek
                        Status Booking</a></p>
            </div>
        </div>
        <p class="copy">© 2026 Lembah Raras Glamping - proyek kuliah</p>
    </div>
</footer>
<script>
    function salin(t, b) { var x = document.createElement('textarea'); x.value = t; document.body.appendChild(x); x.select(); document.execCommand('copy'); x.remove(); b.textContent = 'Tersalin ✓'; }
    document.querySelectorAll('input[type=password]').forEach(function (i) {
        var w = document.createElement('div'); w.style.position = 'relative'; i.parentNode.insertBefore(w, i); w.appendChild(i); i.style.paddingRight = '42px';
        var b = document.createElement('button'); b.type = 'button'; b.textContent = '👁'; b.setAttribute('aria-label', 'Tampilkan password');
        b.style.cssText = 'position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:0;cursor:pointer;font-size:1.1rem';
        b.onclick = function () { i.type = i.type === 'password' ? 'text' : 'password' }; w.appendChild(b);
    });
</script>
</body>

</html>