<button type="button" x-data="{ dark: document.documentElement.classList.contains('dark') }"
        x-on:click="dark = !dark; document.documentElement.classList.toggle('dark', dark); try { localStorage.setItem('theme', dark ? 'dark' : 'light') } catch (e) {}"
        x-bind:aria-label="dark ? 'Cambiar a tema claro' : 'Cambiar a tema oscuro'" {{ $attributes }}>
    <i class="ph-duotone ph-circle-half" aria-hidden="true"></i>
</button>
