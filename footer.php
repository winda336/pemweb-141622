<footer id="kontak">
    <div class="wrap">
        <div class="grid">
            <div>
                <h3>Lembah Raras Glamping</h3>
                <p>Tentrem ing Lembah, Raras ing Ati.</p>
            </div>

            <div>
                <h3>Kontak</h3>
                <p>
                    <a href="https://wa.me/62895391880488" target="_blank" rel="noopener noreferrer">
                        &#128222; 0895-3918-80488
                    </a>
                    <br>
                    <a href="mailto:priscadaniza2018@student.uns.ac.id">
                        &#9993; priscadaniza2018@student.uns.ac.id
                    </a>
                </p>
            </div>

            <div>
                <h3>Menu</h3>
                <p>
                    <a href="unit.php">Daftar Unit</a><br>
                    <a href="artikel.php">Artikel</a><br>
                    <a href="status.php">Cek Status Booking</a>
                </p>
            </div>
        </div>

        <p class="copy">
            &copy; Lembah Raras Glamping 
        </p>
    </div>
</footer>

<style>
    .lr-password-wrap {
        position: relative;
        display: block;
        width: 100%;
    }

    .lr-password-wrap>input {
        width: 100%;
        box-sizing: border-box;
        padding-right: 45px;
        margin: 0;
    }

    .lr-password-wrap>.lr-password-toggle {
        position: absolute;
        right: 12px;
        top: 50%;
        transform: translateY(-50%);
        background: transparent;
        border: none;
        box-shadow: none;
        padding: 0;
        margin: 0;
        width: 22px;
        height: 22px;
        color: #555;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .lr-password-toggle svg {
        width: 20px;
        height: 20px;
        fill: none;
        stroke: currentColor;
        stroke-width: 1.8;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    input::-ms-reveal,
    input::-ms-clear {
        display: none;
    }
</style>

<script>
    function salin(t, b) {
        const x = document.createElement('textarea');
        x.value = t;
        document.body.appendChild(x);
        x.select();
        document.execCommand('copy');
        x.remove();
        b.textContent = 'Tersalin \u2713';
    }

    const eyeOpen = `
    <svg viewBox="0 0 24 24" aria-hidden="true">
        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/>
        <circle cx="12" cy="12" r="3"/>
    </svg>
`;

    const eyeClosed = `
    <svg viewBox="0 0 24 24" aria-hidden="true">
        <path d="M3 3l18 18"/>
        <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/>
        <path d="M9.9 5.2A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a14 14 0 0 1-3.1 3.8"/>
        <path d="M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7c1.4 0 2.7-.3 3.8-.8"/>
    </svg>
`;

    document.querySelectorAll('input[type="password"]').forEach(function (input) {
        let wrapper = input.closest('.password-wrapper');
        let button;

        if (wrapper) {
            button = wrapper.querySelector('.password-toggle');
        } else {
            wrapper = document.createElement('span');
            input.parentNode.insertBefore(wrapper, input);
            wrapper.appendChild(input);
        }

        wrapper.className = 'lr-password-wrap';

        if (!button) {
            button = document.createElement('button');
            wrapper.appendChild(button);
        }

        button.type = 'button';
        button.className = 'lr-password-toggle';

        function updateIcon() {
            const hidden = input.type === 'password';

            button.innerHTML = hidden ? eyeClosed : eyeOpen;

            button.setAttribute(
                'aria-label',
                hidden ? 'Tampilkan password' : 'Sembunyikan password'
            );
        }

        button.onclick = function () {
            input.type = input.type === 'password' ? 'text' : 'password';
            updateIcon();
        };

        updateIcon();
    });
</script>

</body>

</html>
