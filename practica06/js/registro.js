// Registro por pasos (asistente). Valida cada paso antes de avanzar.
// El servidor vuelve a validar todo: esto solo mejora la experiencia.
(function () {
    const cfg = window.REGISTRO || { passMin: 8, userMin: 4, edadMinima: 18, cpMunicipios: {} };
    const form = document.getElementById('registroForm');
    const pasos = Array.from(document.querySelectorAll('.wizard-paso'));
    const alerta = document.getElementById('alerta-global');
    const $ = (id) => document.getElementById(id);
    let actual = 0;

    const RE_NOMBRE = /^[\p{L}\p{M}\s.'-]{2,60}$/u;
    const RE_FACEBOOK = /^https?:\/\/(www\.)?facebook\.com\/\S+$/i;
    const RE_LINKEDIN = /^https?:\/\/([a-z]{2,3}\.)?linkedin\.com\/in\/\S+$/i;
    const RE_RFC = /^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/;
    const RE_USUARIO = new RegExp('^[A-Za-z0-9._-]{' + cfg.userMin + ',50}$');

    /* ---------- errores por campo ---------- */
    function limpiarErrores(paso) {
        paso.querySelectorAll('.campo-error').forEach((e) => e.classList.remove('campo-error'));
        paso.querySelectorAll('.mensaje-error-campo').forEach((e) => e.remove());
    }
    function marcar(id, mensaje) {
        const campo = $(id);
        campo.classList.add('campo-error');
        const span = document.createElement('span');
        span.className = 'mensaje-error-campo';
        span.textContent = mensaje;
        (campo.closest('.campo-password') || campo).insertAdjacentElement('afterend', span);
    }

    function calcularAnios(val) {
        const nac = new Date(val + 'T00:00:00'), hoy = new Date();
        let edad = hoy.getFullYear() - nac.getFullYear();
        const m = hoy.getMonth() - nac.getMonth();
        if (m < 0 || (m === 0 && hoy.getDate() < nac.getDate())) edad--;
        return edad;
    }

    /* ---------- reglas de cada paso: devuelven lista de [id, mensaje] ---------- */
    const reglas = [
        function paso1() {
            const e = [];
            if (!RE_NOMBRE.test($('nombre').value.trim())) e.push(['nombre', 'Escribe tu nombre (solo letras).']);
            if (!RE_NOMBRE.test($('ap_paterno').value.trim())) e.push(['ap_paterno', 'Escribe tu apellido paterno (solo letras).']);
            const am = $('ap_materno').value.trim();
            if (am !== '' && !RE_NOMBRE.test(am)) e.push(['ap_materno', 'Solo letras.']);
            const f = $('fecha_nacimiento').value;
            if (f === '') e.push(['fecha_nacimiento', 'Selecciona tu fecha de nacimiento.']);
            else if (new Date(f + 'T00:00:00') > new Date()) e.push(['fecha_nacimiento', 'La fecha no puede ser futura.']);
            else if (calcularAnios(f) < cfg.edadMinima) e.push(['fecha_nacimiento', 'Debes ser mayor de edad (' + cfg.edadMinima + ' años o más) para continuar.']);
            return e;
        },
        function paso2() {
            const e = [];
            const mail = $('email').value.trim();
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mail)) e.push(['email', 'Escribe un correo válido.']);
            const tel = $('telefono').value.trim();
            if (tel === '') e.push(['telefono', 'El teléfono es obligatorio.']);
            else if (!/^[0-9]{1,10}$/.test(tel)) e.push(['telefono', 'Solo números, máximo 10 dígitos.']);
            const d = $('horario_desde').value, h = $('horario_hasta').value;
            if ((d || h) && (!d || !h)) e.push([d ? 'horario_hasta' : 'horario_desde', 'Completa el horario (desde y hasta).']);
            else if (d && h && d >= h) e.push(['horario_hasta', 'La hora «Hasta» debe ser posterior a «Desde».']);
            if ($('fb_activo').checked && !RE_FACEBOOK.test($('facebook_url').value.trim())) e.push(['facebook_url', 'Escribe un enlace válido de Facebook.']);
            if ($('li_activo').checked && !RE_LINKEDIN.test($('linkedin_url').value.trim())) e.push(['linkedin_url', 'Escribe un enlace válido de LinkedIn.']);
            return e;
        },
        function paso3() {
            const e = [];
            if (!RE_USUARIO.test($('usuario').value.trim())) e.push(['usuario', 'Mínimo ' + cfg.userMin + ' caracteres: letras, números, . - _']);
            const p = $('password').value;
            if (p.length < cfg.passMin) e.push(['password', 'Mínimo ' + cfg.passMin + ' caracteres.']);
            else if (!/\p{Lu}/u.test(p)) e.push(['password', 'Incluye al menos una mayúscula.']);
            else if (!/[^\p{L}\p{N}\s]/u.test(p)) e.push(['password', 'Incluye al menos un símbolo especial.']);
            if ($('confirmar_password').value !== p || $('confirmar_password').value === '') e.push(['confirmar_password', 'Las contraseñas no coinciden.']);
            return e;
        },
        function paso4() {
            const e = [];
            if ($('direccion').value.trim() === '') e.push(['direccion', 'Indica calle y número.']);
            if ($('pais').value.trim() === '') e.push(['pais', 'Indica el país.']);
            if ($('estado_entidad').value.trim() === '') e.push(['estado_entidad', 'Indica el estado.']);
            if ($('ciudad').value.trim() === '') e.push(['ciudad', 'Indica la ciudad o municipio.']);
            const cp = $('codigo_postal').value.trim();
            if (cp !== '' && !/^[0-9]{5}$/.test(cp)) e.push(['codigo_postal', 'El código postal debe tener 5 dígitos.']);
            return e;
        },
        function paso5() {
            const e = [];
            if ($('fact_activa').checked) {
                if (!RE_RFC.test($('fact_rfc').value.trim().toUpperCase())) e.push(['fact_rfc', 'RFC no válido (ej. ABCD010203XYZ).']);
                if ($('fact_razon_social').value.trim() === '') e.push(['fact_razon_social', 'Escribe el nombre o razón social.']);
                if ($('fact_regimen').value === '') e.push(['fact_regimen', 'Selecciona un régimen fiscal.']);
                if ($('fact_uso_cfdi').value === '') e.push(['fact_uso_cfdi', 'Selecciona el uso del CFDI.']);
                if (!/^[0-9]{5}$/.test($('fact_cp').value.trim())) e.push(['fact_cp', 'El código postal fiscal debe tener 5 dígitos.']);
                const a = $('constancia').files[0];
                if (a && !(a.type === 'application/pdf' || /\.pdf$/i.test(a.name))) e.push(['constancia', 'La constancia debe ser un PDF.']);
                else if (a && a.size > 2 * 1024 * 1024) e.push(['constancia', 'El PDF no puede pesar más de 2 MB.']);
            }
            if (!$('terminos').checked) e.push(['terminos', 'Debes aceptar los términos y condiciones para registrarte.']);
            return e;
        },
    ];

    function validarPaso(i) {
        limpiarErrores(pasos[i]);
        const errores = reglas[i]();
        errores.forEach(([id, msg]) => marcar(id, msg));
        alerta.classList.toggle('oculta', errores.length === 0);
        if (errores.length) $(errores[0][0]).focus();
        return errores.length === 0;
    }

    /* ---------- navegación ---------- */
    function mostrar(i) {
        actual = Math.max(0, Math.min(pasos.length - 1, i));
        pasos.forEach((p, n) => p.classList.toggle('paso-activo', n === actual));
        pasos.forEach((p, n) => {
            const ind = $('ind-' + n);
            ind.classList.toggle('activo', n === actual);
            ind.classList.toggle('completado', n < actual);
        });
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    window.moverPaso = function (delta) {
        if (delta > 0 && !validarPaso(actual)) return;
        alerta.classList.add('oculta');
        mostrar(actual + delta);
    };

    // Clic en un icono de la barra: solo se puede volver a pasos ya completados
    pasos.forEach((_, n) => {
        const ind = $('ind-' + n);
        ind.style.cursor = 'pointer';
        ind.addEventListener('click', () => { if (n < actual) mostrar(n); });
    });

    /* ---------- edad ---------- */
    const edadTxt = $('resultadoEdad');
    function calcularEdad() {
        const val = $('fecha_nacimiento').value;
        edadTxt.className = '';
        if (!val) { edadTxt.textContent = 'Selecciona una fecha para calcular tu edad (debes ser mayor de ' + cfg.edadMinima + ' años).'; return; }
        if (new Date(val + 'T00:00:00') > new Date()) { edadTxt.textContent = 'La fecha no puede ser futura.'; edadTxt.className = 'edad-estado--error'; return; }
        const edad = calcularAnios(val);
        const mayor = edad >= cfg.edadMinima;
        edadTxt.textContent = 'Tienes ' + edad + (edad === 1 ? ' año' : ' años') + (mayor ? ' (mayor de edad).' : ' (menor de edad: no puedes registrarte).');
        edadTxt.className = mayor ? 'edad-estado--mayor' : 'edad-estado--menor';
    }
    $('fecha_nacimiento').addEventListener('change', calcularEdad);

    /* ---------- ojo de contraseña ---------- */
    document.querySelectorAll('[data-ojo]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const campo = $(btn.dataset.ojo);
            const ver = campo.type === 'password';
            campo.type = ver ? 'text' : 'password';
            btn.querySelector('i').className = ver ? 'fas fa-eye-slash' : 'fas fa-eye';
        });
    });

    /* ---------- código postal: solo números ---------- */
    const nota = $('notaCP');
    $('codigo_postal').addEventListener('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 5); nota.classList.add('oculta'); });

    /* ---------- ciudad (lista) -> sugiere código postal ---------- */
    const norm = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toLowerCase();
    function sugerirCP() {
        const clave = Object.keys(cfg.cpMunicipios).find((k) => norm(k) === norm($('ciudad').value));
        if (!clave) { nota.classList.add('oculta'); return; }
        $('ciudad').value = clave;
        $('codigo_postal').value = cfg.cpMunicipios[clave];
        nota.classList.remove('oculta');
    }
    $('ciudad').addEventListener('input', sugerirCP);
    $('ciudad').addEventListener('change', sugerirCP);

    /* ---------- casillas que habilitan campos ---------- */
    function enlazar(casilla, campos, ayuda) {
        const aplicar = () => {
            campos.forEach((id) => { $(id).disabled = !$(casilla).checked; });
            if (ayuda) document.querySelectorAll(ayuda).forEach((a) => { a.classList.toggle('oculta', $(casilla).checked); });
            if (!$(casilla).checked) campos.forEach((id) => { const c = $(id); c.classList.remove('campo-error'); const n = c.nextElementSibling; if (n && n.classList.contains('mensaje-error-campo')) n.remove(); });
        };
        $(casilla).addEventListener('change', aplicar);
        aplicar();
    }
    enlazar('fb_activo', ['facebook_url'], '[data-ayuda-de="facebook_url"]');
    enlazar('li_activo', ['linkedin_url'], '[data-ayuda-de="linkedin_url"]');
    enlazar('wa_activo', ['wa_qr'], '[data-ayuda-de="wa_qr"]');
    enlazar('fact_activa', ['fact_rfc', 'fact_razon_social', 'fact_regimen', 'fact_uso_cfdi', 'fact_cp', 'constancia']);
    $('fact_rfc').addEventListener('input', function () { this.value = this.value.toUpperCase(); });
    $('fact_cp').addEventListener('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 5); });

    /* ---------- vista previa local del QR de WhatsApp (no se envía) ---------- */
    const waBox = $('wa_preview'), waTxt = $('wa_texto');
    const waVacio = '<div><i class="fas fa-image fa-3x"></i><p>Ningún archivo seleccionado</p></div>';
    function waLimpiar() { waBox.innerHTML = waVacio; waTxt.textContent = 'Selecciona un archivo de imagen para visualizar tu código QR.'; }
    $('wa_qr').addEventListener('change', function () {
        const f = this.files[0];
        if (!f) { waLimpiar(); return; }
        if (!f.type.startsWith('image/')) {
            waBox.innerHTML = '<div class="preview-error">El archivo seleccionado no es una imagen.</div>';
            return;
        }
        const img = document.createElement('img');
        img.alt = 'Vista previa del código QR de WhatsApp';
        img.src = URL.createObjectURL(f);
        waBox.textContent = '';
        waBox.appendChild(img);
        waTxt.textContent = f.name;
    });
    $('wa_activo').addEventListener('change', function () { if (!this.checked) { $('wa_qr').value = ''; waLimpiar(); } });

    /* ---------- Limpiar: vacía TODO el formulario y vuelve al paso 1 ---------- */
    form.querySelectorAll('input[type="reset"]').forEach((btn) => {
        btn.addEventListener('click', (ev) => {
            ev.preventDefault();
            form.querySelectorAll('input[type="text"], input[type="tel"], input[type="email"], input[type="password"], input[type="date"], input[type="url"], select')
                .forEach((c) => { c.value = ''; });
            form.querySelectorAll('input[type="time"]').forEach((c) => { c.value = c.id === 'horario_desde' ? '09:00' : '18:00'; });
            form.querySelectorAll('input[type="checkbox"]').forEach((c) => { c.checked = false; c.dispatchEvent(new Event('change')); });
            $('constancia').value = ''; $('wa_qr').value = ''; waLimpiar();
            $('notaCP').classList.add('oculta');
            $('pais').value = 'México';
            pasos.forEach(limpiarErrores);
            alerta.classList.add('oculta');
            calcularEdad();
            mostrar(0);
        });
    });

    /* ---------- envío: revisa todos los pasos ---------- */
    form.addEventListener('submit', (ev) => {
        for (let i = 0; i < pasos.length; i++) {
            if (!validarPaso(i)) { ev.preventDefault(); mostrar(i); validarPaso(i); return; }
        }
    });

    // Enter dentro de un campo avanza de paso en vez de enviar el formulario a medias
    form.addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter' && ev.target.tagName === 'INPUT' && ev.target.type !== 'submit' && ev.target.type !== 'reset' && actual < pasos.length - 1) {
            ev.preventDefault();
            moverPaso(1);
        }
    });

    calcularEdad();
    mostrar(parseInt(form.dataset.pasoInicial || '0', 10));
})();
