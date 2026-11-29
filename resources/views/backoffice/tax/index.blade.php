<x-app-layout title="Kelola Pajak" :breadcrumbs="[
    ['label' => 'Uang & Akuntansi', 'url' => route('backoffice.finance.dashboard')],
    ['label' => 'Kelola Pajak'],
]">
    <main class="min-h-screen bg-slate-100 px-6 py-6 text-slate-900 lg:px-10">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.2em] text-amber-700">CV. Maju Bersama</p>
                    <h1 class="mt-1 text-2xl font-bold text-slate-900">Kelola Laporan Pajak</h1>
                    <p class="mt-1 max-w-xl text-sm text-slate-600">Kertas kerja mandiri. Mengubah angka di sini tidak mengubah penjualan kasir maupun Jurnal Umum.</p>
                </div>
                <a href="{{ route('backoffice.tax.create') }}" class="inline-flex items-center justify-center rounded-xl bg-amber-400 px-4 py-2.5 text-sm font-bold text-slate-950 shadow-xs hover:bg-amber-300">
                    Tarik &amp; buat kertas kerja
                </a>
            </div>

            @if (session('success'))
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900">{{ session('success') }}</div>
            @endif

            @if ($isMaster)
                <form method="GET" class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
                    <label class="text-sm font-medium text-slate-800">
                        Cabang
                        <select name="branch_id" class="mt-1 block rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-normal text-slate-900">
                            <option value="">Semua kertas kerja</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((string) request('branch_id') === (string) $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-800 hover:border-amber-400">Terapkan</button>
                </form>
            @endif

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Badan usaha / cakupan</th>
                            <th class="px-4 py-3">Periode</th>
                            <th class="px-4 py-3">Skema</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse ($periods as $period)
                            <tr class="bg-white">
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-slate-900">{{ $period->legal_name }}</p>
                                    <p class="text-xs text-slate-500">{{ $period->scopeLabel() }}</p>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs">{{ $period->period_start->format('d/m/Y') }} – {{ $period->period_end->format('d/m/Y') }}</td>
                                <td class="px-4 py-3">{{ $period->schemeLabel() }}</td>
                                <td class="px-4 py-3">
                                    {{ $period->statusLabel() }}
                                    @if ($period->isLocked())
                                        <span class="ml-1 text-xs font-semibold text-amber-700">Terkunci</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('backoffice.tax.show', $period) }}" class="font-semibold text-amber-700 hover:text-amber-800">Buka</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-10 text-center text-slate-500">Belum ada kertas kerja. Mulai dengan menarik data satu periode.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="text-sm text-slate-600">{{ $periods->links() }}</div>
        </div>
    </main>
</x-app-layout>
