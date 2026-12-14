// Teléfono: solo números y máximo 10 dígitos (teclado, pegar y arrastrar).
document.querySelectorAll('input[data-telefono]').forEach(function (campo) {
    campo.addEventListener('input', function () {
        const limpio = this.value.replace(/\D/g, '').slice(0, 10);
        if (this.value !== limpio) { this.value = limpio; }
    });
    campo.addEventListener('keydown', function (e) {
        // Bloquea letras/símbolos (permite teclas de control y atajos Ctrl/Cmd)
        if (e.key.length === 1 && !/[0-9]/.test(e.key) && !e.ctrlKey && !e.metaKey) {
            e.preventDefault();
        }
    });
});
