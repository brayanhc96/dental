<x-app-layout>
    <x-page-header title="Mi perfil" subtitle="Tus datos de acceso" />

    <div class="max-w-2xl space-y-4">
        <div class="card p-5 xs:p-6"><livewire:profile.update-profile-information-form /></div>
        <div class="card p-5 xs:p-6"><livewire:profile.update-password-form /></div>
        <div class="card p-5 xs:p-6"><livewire:profile.pin-form /></div>
    </div>
</x-app-layout>
