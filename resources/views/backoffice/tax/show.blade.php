@php
    $rupiah = fn (mixed $amount): string => \App\Support\Money::rupiah($amount);
    $percent = fn (mixed $rate): string => \App\Services\Tax\TaxFigures::percentLabel($rate);
    $locked = $period->isLocked();
    $inputClass = 'mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900';
@endphp

<x-app-layout title="Kertas Kerja Pajak" :breadcrumbs="[
    ['label' => 'Kelola Pajak', 'url' => route('backoffice.tax.index')],
    ['label' => $period->scopeLabel()],
]">
    <main class="min-h-screen bg-slate-100 px-4 py-6 text-slate-900 sm:px-6 lg:px-10">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
            @if (session('success'))
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                    <ul class="list-disc pl-4">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <section class="rounded-2xl border border-amber-200 bg-white shadow-xs p-5">
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-amber-700">Badan usaha</p>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">{{ $period->legal_name }}</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $period->scopeLabel() }} · {{ $period->period_start->format('d/m/Y') }} – {{ $period->period_end->format('d/m/Y') }}</p>
                <p class="mt-2 text-sm text-slate-500">{{ $period->schemeLabel() }} · dasar {{ $period->baseLabel() }} · tarif {{ $percent($period->pph_rate) }} · {{ $period->ppnModeLabel() }}</p>
                @if ($locked)
                    <p class="mt-3 text-sm font-semibold text-amber-700">Periode terkunci. Angka tidak bisa diubah sampai dibuka kembali.</p>
                @endif
            </section>

            <ol class="grid gap-3 sm:grid-cols-4">
                @foreach (['Tarik data kasir', 'Sesuaikan baris', 'Baca ringkasan', 'Kunci & ekspor'] as $index => $step)
                    <li class="rounded-xl border border-slate-200 bg-white shadow-xs px-3 py-3 text-sm">
                        <span class="font-mono text-xs text-amber-700">0{{ $index + 1 }}</span>
                        <p class="font-semibold">{{ $step }}</p>
                    </li>
                @endforeach
            </ol>

            <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['Omzet kotor', 'Uang penjualan sebelum potongan.'],
                    ['Retur / potongan', 'Barang yang dikembalikan dan diskon. Keduanya mengurangi omzet.'],
                    ['DPP', 'Dasar pengenaan, yaitu bagian harga sebelum PPN pada barang kena pajak.'],
                    ['Estimasi pajak', 'Perkiraan pajak menurut tarif yang Anda pilih. Ini simulasi kertas kerja, bukan tagihan resmi.'],
                ] as [$title, $text])
                    <div class="rounded-xl border border-slate-200 bg-white px-3 py-3 text-xs text-slate-600 shadow-xs">
                        <p class="font-semibold text-slate-900">{{ $title }}</p>
                        <p class="mt-1">{{ $text }}</p>
                    </div>
                @endforeach
            </section>

            <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-2xl border border-slate-200 bg-white shadow-xs p-4">
                    <p class="text-xs uppercase tracking-wider text-slate-500">Penjualan POS tertarik</p>
                    <p class="mt-2 text-right font-mono text-xl tabular-nums">{{ $rupiah($summary['penjualan_tertarik']) }}</p>
                </article>
                <article class="rounded-2xl border border-slate-200 bg-white shadow-xs p-4">
                    <p class="text-xs uppercase tracking-wider text-slate-500">Pengecualian &amp; penyesuaian</p>
                    <p class="mt-2 text-right font-mono text-lg tabular-nums">{{ $rupiah($summary['pengecualian']) }}</p>
                    <p class="text-right text-xs text-slate-500">Penyesuaian omzet {{ $rupiah($summary['penyesuaian_omzet']) }}</p>
                </article>
                <article class="rounded-2xl border border-slate-200 bg-white shadow-xs p-4">
                    <p class="text-xs uppercase tracking-wider text-slate-500">{{ $period->baseLabel() }}</p>
                    <p class="mt-2 text-right font-mono text-xl tabular-nums">{{ $rupiah($summary['dasar']) }}</p>
                    <p class="text-right text-xs text-slate-500">DPP {{ $rupiah($summary['dpp_efektif']) }}</p>
                </article>
                <article class="rounded-2xl border border-amber-300 bg-amber-50 p-4">
                    <p class="text-xs uppercase tracking-wider text-amber-700">Estimasi pajak terutang</p>
                    <p class="mt-2 text-right font-mono text-2xl font-bold tabular-nums text-amber-800">{{ $rupiah($summary['estimasi_pph']) }}</p>
                    <p class="text-right text-xs text-amber-800">PPN {{ $rupiah($summary['ppn']) }}</p>
                </article>
            </section>

            <section class="grid gap-2 rounded-2xl border border-slate-200 bg-white shadow-xs p-4 text-sm sm:grid-cols-3 lg:grid-cols-6">
                @foreach ([
                    'Omzet kotor' => $summary['omzet_kotor'],
                    'Potongan' => $summary['potongan'],
                    'Retur' => $summary['retur'],
                    'Omzet bersih' => $summary['omzet_bersih'],
                    'DPP efektif' => $summary['dpp_efektif'],
                    'PPN' => $summary['ppn'],
                ] as $label => $amount)
                    <div>
                        <p class="text-xs text-slate-500">{{ $label }}</p>
                        <p class="text-right font-mono tabular-nums">{{ $rupiah($amount) }}</p>
                    </div>
                @endforeach
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white shadow-xs p-5">
                <h2 class="text-sm font-bold text-amber-700">Pengaturan hitungan</h2>
                <form method="POST" action="{{ route('backoffice.tax.settings.update', $period) }}" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @csrf
                    @method('PUT')
                    <label class="text-sm sm:col-span-2">Nama badan usaha
                        <input name="legal_name" value="{{ old('legal_name', $period->legal_name) }}" @disabled($locked) class="{{ $inputClass }}">
                    </label>
                    <label class="text-sm">Skema
                        <select name="scheme" @disabled($locked) class="{{ $inputClass }}">
                            <option value="pph_final_umkm" @selected($period->scheme === 'pph_final_umkm')>PPh Final UMKM</option>
                            <option value="pembukuan" @selected($period->scheme === 'pembukuan')>Pembukuan</option>
                            <option value="custom" @selected($period->scheme === 'custom')>Kustom</option>
                        </select>
                    </label>
                    <label class="text-sm">Dasar pajak
                        <select name="base_mode" @disabled($locked) class="{{ $inputClass }}">
                            <option value="omzet_bersih" @selected($period->base_mode === 'omzet_bersih')>Omzet bersih</option>
                            <option value="dpp" @selected($period->base_mode === 'dpp')>DPP efektif</option>
                        </select>
                    </label>
                    <label class="text-sm">Mode PPN
                        <select name="ppn_mode" @disabled($locked) class="{{ $inputClass }}">
                            <option value="none" @selected($period->ppn_mode === 'none')>Tidak dihitung</option>
                            <option value="stored" @selected($period->ppn_mode === 'stored')>PPN tercatat di kasir</option>
                            <option value="recalculated" @selected($period->ppn_mode === 'recalculated')>Hitung ulang dari DPP</option>
                        </select>
                    </label>
                    <label class="text-sm">Tarif PPh (%)
                        <input type="number" name="pph_rate" step="0.0001" min="0" max="100" value="{{ $period->pph_rate }}" @disabled($locked) class="{{ $inputClass }} font-mono">
                    </label>
                    <label class="text-sm">Tarif PPN (%)
                        <input type="number" name="ppn_rate" step="0.0001" min="0" max="100" value="{{ $period->ppn_rate }}" @disabled($locked) class="{{ $inputClass }} font-mono">
                    </label>
                    @unless ($locked)
                        <div class="flex items-end">
                            <button class="rounded-xl bg-amber-400 px-4 py-2 text-sm font-bold text-slate-950 hover:bg-amber-300">Hitung ulang</button>
                        </div>
                    @endunless
                </form>
            </section>

            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('backoffice.tax.sync', $period) }}">
                    @csrf
                    <button @disabled($locked) class="rounded-xl border border-slate-300 bg-white text-slate-800 px-4 py-2 text-sm font-semibold hover:border-amber-400 disabled:opacity-40">Sinkronkan transaksi baru</button>
                </form>
                <a href="{{ route('backoffice.tax.export', $period) }}" class="rounded-xl border border-slate-300 bg-white text-slate-800 px-4 py-2 text-sm font-semibold hover:border-amber-400">Unduh CSV</a>
                <a href="{{ route('backoffice.tax.print', $period) }}" target="_blank" rel="noopener" class="rounded-xl border border-slate-300 bg-white text-slate-800 px-4 py-2 text-sm font-semibold hover:border-amber-400">Tampilan cetak</a>
                @if ($locked)
                    <form method="POST" action="{{ route('backoffice.tax.reopen', $period) }}">
                        @csrf
                        <button class="rounded-xl bg-amber-400 px-4 py-2 text-sm font-bold text-slate-950">Buka kembali</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('backoffice.tax.lock', $period) }}">
                        @csrf
                        <button class="rounded-xl bg-amber-400 px-4 py-2 text-sm font-bold text-slate-950">Kunci periode</button>
                    </form>
                @endif
            </div>

            <section class="rounded-2xl border border-slate-200 bg-white shadow-xs p-5">
                <h2 class="text-sm font-bold">Checklist periode</h2>
                <form method="POST" action="{{ route('backoffice.tax.status.update', $period) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                    @csrf
                    @method('PUT')
                    <label class="text-sm">Status
                        <select name="status" class="{{ $inputClass }}">
                            @foreach (['draft' => 'Data ditarik', 'reviewed' => 'Sudah dicek', 'ready' => 'Siap rekap', 'paid' => 'Sudah disetor', 'reported' => 'Sudah dilaporkan'] as $value => $label)
                                <option value="{{ $value }}" @selected($period->status === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm">Nomor NTPN
                        <input name="payment_reference" value="{{ old('payment_reference', $period->payment_reference) }}" class="{{ $inputClass }}">
                    </label>
                    <label class="text-sm sm:col-span-2">Catatan bukti bayar
                        <textarea name="payment_note" rows="2" class="{{ $inputClass }}">{{ old('payment_note', $period->payment_note) }}</textarea>
                    </label>
                    <label class="text-sm sm:col-span-2">Catatan pelaporan
                        <textarea name="reported_note" rows="2" class="{{ $inputClass }}">{{ old('reported_note', $period->reported_note) }}</textarea>
                    </label>
                    <button class="w-fit rounded-xl border border-amber-300 px-4 py-2 text-sm font-semibold text-amber-800">Simpan status</button>
                </form>
            </section>

            @unless ($locked)
                <section class="grid gap-4 lg:grid-cols-2" x-data="{ manual: false, adjustment: false }">
                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
                        <button type="button" @click="manual = !manual" class="text-sm font-bold text-amber-700">+ Tambah catatan manual</button>
                        <form method="POST" action="{{ route('backoffice.tax.manual-items.store', $period) }}" class="mt-3 grid gap-2" x-show="manual" x-cloak>
                            @csrf
                            @if ($period->branch_id === null)
                                <label class="text-xs">Cabang
                                    <select name="branch_id" class="{{ $inputClass }}">
                                        @foreach ($branches as $branch)
                                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                            <label class="text-xs">Jenis
                                <select name="line_role" class="{{ $inputClass }}">
                                    <option value="income">Penambah pemasukan</option>
                                    <option value="return">Pengurang / retur</option>
                                </select>
                            </label>
                            <div class="grid grid-cols-2 gap-2">
                                <label class="text-xs">Tanggal <input type="date" name="document_date" value="{{ $period->period_start->toDateString() }}" class="{{ $inputClass }}"></label>
                                <label class="text-xs">Nomor <input name="document_number" class="{{ $inputClass }}"></label>
                                <label class="text-xs">Kotor <input type="number" step="0.01" min="0" name="gross" value="0" class="{{ $inputClass }} font-mono"></label>
                                <label class="text-xs">Potongan <input type="number" step="0.01" min="0" name="discount" value="0" class="{{ $inputClass }} font-mono"></label>
                                <label class="text-xs">Nilai bersih <input type="number" step="0.01" min="0" name="net" value="0" class="{{ $inputClass }} font-mono"></label>
                                <label class="text-xs">DPP <input type="number" step="0.01" min="0" name="dpp" value="0" class="{{ $inputClass }} font-mono"></label>
                                <label class="text-xs">PPN <input type="number" step="0.01" min="0" name="tax" value="0" class="{{ $inputClass }} font-mono"></label>
                            </div>
                            <label class="text-xs">Alasan <input name="reason" required class="{{ $inputClass }}"></label>
                            <button class="rounded-lg bg-amber-400 px-3 py-2 text-sm font-bold text-slate-950">Simpan catatan</button>
                        </form>
                    </div>
                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
                        <button type="button" @click="adjustment = !adjustment" class="text-sm font-bold text-amber-700">+ Tambah penyesuaian</button>
                        <form method="POST" action="{{ route('backoffice.tax.adjustments.store', $period) }}" class="mt-3 grid gap-2" x-show="adjustment" x-cloak>
                            @csrf
                            <label class="text-xs">Arah
                                <select name="direction" class="{{ $inputClass }}">
                                    <option value="increase">Penambah (+)</option>
                                    <option value="decrease">Pengurang (−)</option>
                                </select>
                            </label>
                            <label class="text-xs">Jumlah <input type="number" step="0.01" min="0.01" name="amount" required class="{{ $inputClass }} font-mono"></label>
                            <label class="text-xs">Dampak ke
                                <select name="effect" class="{{ $inputClass }}">
                                    <option value="omzet">Omzet</option>
                                    <option value="dpp">DPP</option>
                                    <option value="ppn">PPN</option>
                                </select>
                            </label>
                            <label class="text-xs">Alasan <input name="reason" required class="{{ $inputClass }}"></label>
                            <button class="rounded-lg bg-amber-400 px-3 py-2 text-sm font-bold text-slate-950">Simpan penyesuaian</button>
                        </form>
                    </div>
                </section>
            @endunless

            <form method="GET" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="view" value="{{ $viewMode }}">
                <label class="text-xs">Cari nomor
                    <input name="q" value="{{ request('q') }}" class="{{ $inputClass }}">
                </label>
                <label class="text-xs">Status baris
                    <select name="inclusion" class="{{ $inputClass }}">
                        <option value="">Semua</option>
                        <option value="included" @selected(request('inclusion') === 'included')>Masuk hitungan</option>
                        <option value="excluded" @selected(request('inclusion') === 'excluded')>Dikecualikan</option>
                    </select>
                </label>
                <label class="text-xs">Sumber
                    <select name="kind" class="{{ $inputClass }}">
                        <option value="">Semua</option>
                        <option value="pos" @selected(request('kind') === 'pos')>Kasir</option>
                        <option value="manual" @selected(request('kind') === 'manual')>Manual</option>
                    </select>
                </label>
                <button class="rounded-lg border border-slate-300 bg-white text-slate-800 px-3 py-2 text-sm">Saring</button>
                <a href="{{ route('backoffice.tax.show', ['taxPeriod' => $period, 'view' => 'lines']) }}" class="text-sm {{ $viewMode === 'lines' ? 'text-amber-700' : 'text-slate-500' }}">Rincian nota</a>
                <a href="{{ route('backoffice.tax.show', ['taxPeriod' => $period, 'view' => 'daily']) }}" class="text-sm {{ $viewMode === 'daily' ? 'text-amber-700' : 'text-slate-500' }}">Rekap harian</a>
            </form>

            @if ($viewMode === 'daily')
                <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-xs">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-3 py-2 text-left">Tanggal</th>
                                <th class="px-3 py-2 text-right">Penjualan bersih</th>
                                <th class="px-3 py-2 text-right">Retur</th>
                                <th class="px-3 py-2 text-right">Net</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items->groupBy(fn ($item) => $item->document_date->toDateString()) as $date => $group)
                                @php
                                    $income = '0.00';
                                    $returns = '0.00';
                                    foreach ($group as $row) {
                                        if (! $row->isIncluded()) {
                                            continue;
                                        }
                                        if ($row->isReturn()) {
                                            $returns = \App\Services\Tax\TaxFigures::add($returns, $row->adjusted_net);
                                        } else {
                                            $income = \App\Services\Tax\TaxFigures::add($income, $row->adjusted_net);
                                        }
                                    }
                                @endphp
                                <tr class="border-t border-slate-200">
                                    <td class="px-3 py-2">{{ $date }}</td>
                                    <td class="px-3 py-2 text-right font-mono tabular-nums">{{ $rupiah($income) }}</td>
                                    <td class="px-3 py-2 text-right font-mono tabular-nums">{{ $rupiah($returns) }}</td>
                                    <td class="px-3 py-2 text-right font-mono tabular-nums">{{ $rupiah(\App\Services\Tax\TaxFigures::sub($income, $returns)) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-xs">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-3 py-2">Tanggal</th>
                            <th class="px-3 py-2">Nomor</th>
                            <th class="px-3 py-2">Sumber</th>
                            <th class="px-3 py-2 text-right">Kotor</th>
                            <th class="px-3 py-2 text-right">Potongan</th>
                            <th class="px-3 py-2 text-right">Bersih</th>
                            <th class="px-3 py-2 text-right">DPP</th>
                            <th class="px-3 py-2 text-right">PPN</th>
                            <th class="px-3 py-2">Status</th>
                            <th class="px-3 py-2">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse ($items as $item)
                            <tr class="{{ $item->isIncluded() ? '' : 'opacity-60' }}">
                                <td class="px-3 py-2 whitespace-nowrap">{{ $item->document_date->format('d/m/Y') }}</td>
                                <td class="px-3 py-2 font-mono text-xs">{{ $item->document_number }}</td>
                                <td class="px-3 py-2">{{ $item->sourceLabel() }}</td>
                                <td class="px-3 py-2 text-right font-mono tabular-nums">{{ $rupiah($item->adjusted_gross) }}</td>
                                <td class="px-3 py-2 text-right font-mono tabular-nums">{{ $rupiah($item->adjusted_discount) }}</td>
                                <td class="px-3 py-2 text-right font-mono tabular-nums">{{ $rupiah($item->adjusted_net) }}</td>
                                <td class="px-3 py-2 text-right font-mono tabular-nums">{{ $rupiah($item->adjusted_dpp) }}</td>
                                <td class="px-3 py-2 text-right font-mono tabular-nums">{{ $rupiah($item->adjusted_tax) }}</td>
                                <td class="px-3 py-2 text-xs">
                                    {{ $item->isIncluded() ? 'Masuk' : 'Dikecualikan' }}
                                    @if ($item->sync_status === 'conflict')
                                        <span class="block text-amber-700">Angka kasir berubah</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2">
                                    @unless ($locked)
                                        <div class="flex flex-col gap-1">
                                            @if ($item->isIncluded())
                                                <form method="POST" action="{{ route('backoffice.tax.items.inclusion', $period) }}">
                                                    @csrf
                                                    <input type="hidden" name="item_ids[]" value="{{ $item->id }}">
                                                    <input type="hidden" name="action" value="exclude">
                                                    <input name="reason" placeholder="Alasan" required class="mb-1 w-28 rounded border border-slate-300 bg-white text-slate-900 px-2 py-1 text-xs">
                                                    <button class="text-xs font-semibold text-rose-700">Kecualikan</button>
                                                </form>
                                            @else
                                                <form method="POST" action="{{ route('backoffice.tax.items.inclusion', $period) }}">
                                                    @csrf
                                                    <input type="hidden" name="item_ids[]" value="{{ $item->id }}">
                                                    <input type="hidden" name="action" value="include">
                                                    <button class="text-xs font-semibold text-emerald-700">Masukkan lagi</button>
                                                </form>
                                            @endif
                                            @if ($item->isManual())
                                                <form method="POST" action="{{ route('backoffice.tax.items.destroy', [$period, $item]) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="text-xs font-semibold text-rose-700">Hapus</button>
                                                </form>
                                            @endif
                                        </div>
                                        <details class="mt-1">
                                            <summary class="cursor-pointer text-xs text-amber-700">Edit nilai</summary>
                                            <form method="POST" action="{{ route('backoffice.tax.items.update', [$period, $item]) }}" class="mt-2 grid w-44 gap-1">
                                                @csrf
                                                @method('PUT')
                                                @foreach (['adjusted_gross' => 'Kotor', 'adjusted_discount' => 'Potongan', 'adjusted_net' => 'Bersih', 'adjusted_dpp' => 'DPP', 'adjusted_tax' => 'PPN', 'adjusted_exempt' => 'Non-PPN'] as $field => $label)
                                                    <label class="text-[10px] text-slate-500">{{ $label }}
                                                        <input type="number" step="0.01" min="0" name="{{ $field }}" value="{{ $item->{$field} }}" class="w-full rounded border border-slate-300 bg-white text-slate-900 px-2 py-1 font-mono text-xs">
                                                    </label>
                                                @endforeach
                                                <input name="reason" placeholder="Alasan ubah" required class="rounded border border-slate-300 bg-white text-slate-900 px-2 py-1 text-xs">
                                                <button class="rounded bg-amber-400 px-2 py-1 text-xs font-bold text-slate-950">Simpan</button>
                                            </form>
                                        </details>
                                        @if ($item->sync_status !== 'synced')
                                            <form method="POST" action="{{ route('backoffice.tax.items.resolve', [$period, $item]) }}" class="mt-1">
                                                @csrf
                                                <input type="hidden" name="decision" value="accept">
                                                <button class="text-xs text-amber-800">Pakai angka kasir</button>
                                            </form>
                                            <form method="POST" action="{{ route('backoffice.tax.items.resolve', [$period, $item]) }}">
                                                @csrf
                                                <input type="hidden" name="decision" value="keep">
                                                <button class="text-xs text-slate-600">Pertahankan suntingan</button>
                                            </form>
                                        @endif
                                    @endunless
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="px-3 py-8 text-center text-slate-500">Tidak ada baris pada saringan ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
                <h2 class="text-sm font-bold">Penyesuaian manual</h2>
                <ul class="mt-3 divide-y divide-slate-200 text-sm">
                    @forelse ($adjustments as $adjustment)
                        <li class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="font-semibold">{{ $adjustment->direction === 'decrease' ? 'Pengurang' : 'Penambah' }} {{ $rupiah($adjustment->amount) }} · {{ $adjustment->effectLabel() }}</p>
                                <p class="text-xs text-slate-500">{{ $adjustment->reason }}</p>
                            </div>
                            @unless ($locked)
                                <div class="flex flex-wrap gap-3">
                                    <details>
                                        <summary class="cursor-pointer text-xs text-amber-700">Edit</summary>
                                        <form method="POST" action="{{ route('backoffice.tax.adjustments.update', [$period, $adjustment]) }}" class="mt-2 grid w-48 gap-1">
                                            @csrf
                                            @method('PUT')
                                            <select name="direction" class="rounded border border-slate-300 bg-white text-slate-900 px-2 py-1 text-xs">
                                                <option value="increase" @selected($adjustment->direction === 'increase')>Penambah</option>
                                                <option value="decrease" @selected($adjustment->direction === 'decrease')>Pengurang</option>
                                            </select>
                                            <input type="number" step="0.01" min="0.01" name="amount" value="{{ $adjustment->amount }}" class="rounded border border-slate-300 bg-white text-slate-900 px-2 py-1 font-mono text-xs">
                                            <select name="effect" class="rounded border border-slate-300 bg-white text-slate-900 px-2 py-1 text-xs">
                                                <option value="omzet" @selected($adjustment->effect === 'omzet')>Omzet</option>
                                                <option value="dpp" @selected($adjustment->effect === 'dpp')>DPP</option>
                                                <option value="ppn" @selected($adjustment->effect === 'ppn')>PPN</option>
                                            </select>
                                            <input name="reason" value="{{ $adjustment->reason }}" required class="rounded border border-slate-300 bg-white text-slate-900 px-2 py-1 text-xs">
                                            <button class="rounded bg-amber-400 px-2 py-1 text-xs font-bold text-slate-950">Simpan</button>
                                        </form>
                                    </details>
                                    <form method="POST" action="{{ route('backoffice.tax.adjustments.destroy', [$period, $adjustment]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="text-xs font-semibold text-rose-700">Hapus</button>
                                    </form>
                                </div>
                            @endunless
                        </li>
                    @empty
                        <li class="py-3 text-slate-500">Belum ada penyesuaian.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </main>
</x-app-layout>
