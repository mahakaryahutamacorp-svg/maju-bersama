<x-app-layout title="Tarik Data Pajak" :breadcrumbs="[
    ['label' => 'Kelola Pajak', 'url' => route('backoffice.tax.index')],
    ['label' => 'Tarik data'],
]">
    <main class="min-h-screen bg-slate-100 px-6 py-6 text-slate-900 lg:px-10">
        <div class="mx-auto w-full max-w-3xl">
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-amber-700">Langkah 1</p>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">Tarik &amp; buat kertas kerja</h1>
            <p class="mt-2 text-sm text-slate-600">Pilih cabang dan periode. Sistem menyalin omzet, potongan, retur, DPP, dan PPN dari kasir. Nota aslinya tetap utuh.</p>

            @if ($errors->any())
                <div class="mt-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                    <ul class="list-disc pl-4">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('backoffice.tax.store') }}" class="mt-6 space-y-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs" x-data="{ mode: '{{ old('period_mode', 'month') }}', scheme: '{{ old('scheme', 'pph_final_umkm') }}' }">
                @csrf
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3">
                    <p class="text-xs uppercase tracking-wider text-amber-700">Badan usaha</p>
                    <p class="text-lg font-bold text-slate-900">CV. Maju Bersama</p>
                </div>

                @if ($isMaster)
                    <label class="block text-sm font-medium text-slate-800">
                        Cabang / unit
                        <select name="branch_id" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal text-slate-900">
                            <option value="">Gabungan cabang</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((string) old('branch_id') === (string) $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif

                <fieldset class="space-y-3">
                    <legend class="text-sm font-semibold text-slate-900">Periode</legend>
                    <label class="flex items-center gap-2 text-sm text-slate-800"><input type="radio" name="period_mode" value="month" class="accent-amber-600" x-model="mode"> Bulan kalender</label>
                    <div class="grid grid-cols-2 gap-3" x-show="mode === 'month'" x-cloak>
                        <label class="text-sm font-medium text-slate-800">Bulan
                            <input type="number" name="month" min="1" max="12" value="{{ old('month', now()->month) }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal text-slate-900">
                        </label>
                        <label class="text-sm font-medium text-slate-800">Tahun
                            <input type="number" name="year" min="2020" max="2100" value="{{ old('year', now()->year) }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal text-slate-900">
                        </label>
                    </div>
                    <label class="flex items-center gap-2 text-sm text-slate-800"><input type="radio" name="period_mode" value="custom" class="accent-amber-600" x-model="mode"> Rentang tanggal</label>
                    <div class="grid grid-cols-2 gap-3" x-show="mode === 'custom'" x-cloak>
                        <label class="text-sm font-medium text-slate-800">Mulai
                            <input type="date" name="start_date" value="{{ old('start_date') }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal text-slate-900">
                        </label>
                        <label class="text-sm font-medium text-slate-800">Sampai
                            <input type="date" name="end_date" value="{{ old('end_date') }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal text-slate-900">
                        </label>
                    </div>
                </fieldset>

                <fieldset class="space-y-2">
                    <legend class="text-sm font-semibold text-slate-900">Mode perhitungan</legend>
                    <label class="flex items-start gap-2 text-sm text-slate-800"><input type="radio" name="scheme" value="pph_final_umkm" class="mt-1 accent-amber-600" x-model="scheme"> <span><strong>PPh Final UMKM</strong> — 0,5% dari omzet bersih. Pilihan paling mudah.</span></label>
                    <label class="flex items-start gap-2 text-sm text-slate-800"><input type="radio" name="scheme" value="pembukuan" class="mt-1 accent-amber-600" x-model="scheme"> <span><strong>Pembukuan</strong> — simulasi DPP dan PPN yang sudah tercatat di kasir.</span></label>
                    <label class="flex items-start gap-2 text-sm text-slate-800"><input type="radio" name="scheme" value="custom" class="mt-1 accent-amber-600" x-model="scheme"> <span><strong>Kustom</strong> — Anda mengatur dasar dan tarif sendiri.</span></label>
                </fieldset>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="text-sm font-medium text-slate-800">Dasar pajak
                        <select name="base_mode" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal text-slate-900">
                            <option value="omzet_bersih" @selected(old('base_mode', 'omzet_bersih') === 'omzet_bersih')>Omzet bersih</option>
                            <option value="dpp" @selected(old('base_mode') === 'dpp')>DPP efektif</option>
                        </select>
                    </label>
                    <label class="text-sm font-medium text-slate-800">Mode PPN
                        <select name="ppn_mode" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal text-slate-900">
                            <option value="none">Tidak dihitung</option>
                            <option value="stored" @selected(old('ppn_mode') === 'stored')>Pakai PPN tercatat di kasir</option>
                            <option value="recalculated" @selected(old('ppn_mode') === 'recalculated')>Hitung ulang dari DPP</option>
                        </select>
                    </label>
                    <label class="text-sm font-medium text-slate-800">Tarif PPh (%)
                        <input type="number" name="pph_rate" step="0.0001" min="0" max="100" value="{{ old('pph_rate', '0.5') }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono font-normal text-slate-900">
                    </label>
                    <label class="text-sm font-medium text-slate-800">Tarif PPN (%)
                        <input type="number" name="ppn_rate" step="0.0001" min="0" max="100" value="{{ old('ppn_rate', '11') }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono font-normal text-slate-900">
                    </label>
                </div>
                <p class="text-xs text-slate-600" x-show="scheme === 'pph_final_umkm'">Untuk UMKM, dasar yang dipakai adalah omzet bersih dan tarif bawaan 0,5%. Anda tetap bisa mengubahnya nanti.</p>

                <button type="submit" class="w-full rounded-xl bg-amber-400 px-4 py-3 text-sm font-bold text-slate-950 hover:bg-amber-300">Tarik &amp; buat kertas kerja pajak</button>
            </form>
        </div>
    </main>
</x-app-layout>
