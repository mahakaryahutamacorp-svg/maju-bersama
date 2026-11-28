<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="pos-token" content="{{ $previewToken }}">
    <title>Penjualan Kasir | Maju Bersama ERP</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#020617">
    <style>
        [x-cloak] { display: none !important; }
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/dexie@3.2.4/dist/dexie.min.js"></script>
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased">
    @include('partials.internal-message-notifier')
    <div 
        x-data="posApp({{ Js::from($products) }}, {{ Js::from($categories) }}, { hasActiveShift: {{ $hasActiveShift ? 'true' : 'false' }}, expectedBalance: {{ (float) $expectedBalance }}, branchId: {{ (int) $operatingBranch->id }}, cashierName: {{ Js::from($currentUser->name) }} }, {{ Js::from($customers ?? []) }}, {{ Js::from($customerGroups ?? []) }})" 
        class="min-h-screen flex flex-col"
        @keydown.window.escape="handleEscapeKey()"
        @keydown.window.f9.prevent="handlePaymentShortcut()"
    >
        <!-- Header Utama Kasir -->
        <header class="border-b border-slate-800 bg-slate-950 text-white shadow-md">
            <div class="mx-auto flex max-w-7xl items-center justify-between px-6 py-3.5 lg:px-8">
                <div class="flex items-center gap-3">
                    <a href="/backoffice" class="block">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.24em] text-amber-400">Maju Bersama ERP</p>
                        <h1 class="text-lg font-bold tracking-tight flex items-center gap-2">
                            <span>Kasir POS Multi-Store</span>
                            <span class="rounded bg-sky-500/20 px-2 py-0.5 text-xs text-sky-300 font-mono">{{ $operatingBranch->name ?? $currentUser->branch?->name ?? 'Cabang Pusat' }}</span>
                            @if ($currentUser->isMaster())
                                <a href="{{ route('pos') }}" class="text-[11px] font-semibold text-amber-300 hover:text-amber-200">Ganti cabang</a>
                            @endif
                        </h1>
                    </a>
                    <!-- Indikator Offline Mode -->
                    <span x-show="!isOnline" x-cloak class="rounded-full bg-amber-500/20 px-2.5 py-1 text-[11px] font-bold text-amber-300 border border-amber-500/30 flex items-center gap-1.5" title="Mode Offline (Tersimpan ke IndexedDB)">
                        <span class="h-1.5 w-1.5 rounded-full bg-amber-400 animate-pulse"></span>
                        <span>Mode Offline</span>
                    </span>
                </div>

                <div class="flex items-center gap-4">
                    @can('use-internal-messages')
                        @php($posUnreadCount = \App\Models\InternalMessage::unreadTotalForUser(auth()->user()))
                        <a href="{{ route('backoffice.messages.index') }}" data-internal-unread="{{ $posUnreadCount }}" class="relative inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-2.5 py-1.5 text-xs font-semibold text-slate-200 hover:bg-slate-800" title="Pesan Internal">
                            <svg class="h-3.5 w-3.5 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" /></svg>
                            <span class="hidden sm:inline">Pesan</span>
                            <span
                                @if ($posUnreadCount < 1) x-cloak @endif
                                x-show="$store.internalMessages.unread > 0"
                                class="inline-flex min-w-4 items-center justify-center rounded-full bg-rose-500 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white"
                                x-text="$store.internalMessages.unread > 99 ? '99+' : $store.internalMessages.unread"
                            >{{ $posUnreadCount > 99 ? '99+' : ($posUnreadCount > 0 ? $posUnreadCount : '') }}</span>
                        </a>
                    @endcan
                    <nav class="hidden items-center gap-3 text-xs text-slate-300 sm:flex font-medium">
                        <a href="/inventory" class="hover:text-white px-2 py-1 rounded hover:bg-slate-800">Persediaan Barang</a>
                        <a href="/inventory/adjustments" class="hover:text-white px-2 py-1 rounded hover:bg-slate-800">Stok Opname</a>
                        <a href="/reports/inventory/stock-card" class="hover:text-white px-2 py-1 rounded hover:bg-slate-800">Kartu Stok</a>
                        <a href="/backoffice" class="hover:text-white px-2 py-1 rounded hover:bg-slate-800">Panel Admin</a>
                    </nav>

                    <div class="flex items-center gap-3 border-l border-slate-800 pl-4">
                        @can('record-branch-expenses')
                            <button
                                type="button"
                                @click="expenseModalOpen = true"
                                class="rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-bold text-white shadow-xs hover:bg-amber-500 transition"
                                title="Catat pengeluaran dari kas cabang"
                            >
                                Catat Pengeluaran
                            </button>
                        @endcan
                        @if ($hasActiveShift)
                            <div class="flex items-center gap-2">
                                <span class="rounded-full bg-emerald-500/20 px-2.5 py-1 text-[11px] font-bold text-emerald-300 flex items-center gap-1.5 border border-emerald-500/30">
                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                    <span>Shift #{{ $activeShift->id }} ({{ $activeShift->cashRegister?->name }})</span>
                                </span>
                                <button 
                                    type="button" 
                                    @click="openCloseShiftModal()" 
                                    id="btn-tutup-shift"
                                    class="rounded-lg bg-rose-600 px-3 py-1.5 text-xs font-bold text-white shadow-xs hover:bg-rose-700 transition flex items-center gap-1.5"
                                >
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                                    Tutup Shift
                                </button>
                            </div>
                        @else
                            <span class="rounded-full bg-rose-500/20 px-2.5 py-1 text-[11px] font-bold text-rose-300 border border-rose-500/30 flex items-center gap-1.5">
                                <span class="h-1.5 w-1.5 rounded-full bg-rose-400"></span>
                                <span>Shift Belum Dibuka</span>
                            </span>
                        @endif

                        <span class="text-xs text-slate-400">Kasir: <strong class="text-white">{{ $currentUser->name }}</strong></span>
                        <form method="POST" action="/logout" class="inline">
                            @csrf
                            <button type="submit" class="rounded-lg bg-slate-800 px-2.5 py-1 text-xs font-semibold text-slate-300 hover:bg-slate-700 transition">
                                Keluar
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <!-- Flash Message Notification -->
        @if (session('success'))
            <div class="mx-auto max-w-7xl px-6 pt-4 lg:px-8 w-full">
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-xs font-semibold text-emerald-800 flex items-center gap-2 shadow-xs">
                    <svg class="h-4 w-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                    <span>{{ session('success') }}</span>
                </div>
            </div>
        @endif
        @if (session('error'))
            <div class="mx-auto max-w-7xl px-6 pt-4 lg:px-8 w-full">
                <div class="rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-xs font-semibold text-rose-800 flex items-center gap-2 shadow-xs">
                    <svg class="h-4 w-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span>{{ session('error') }}</span>
                </div>
            </div>
        @endif
        @if ($errors->any())
            <div class="mx-auto max-w-7xl px-6 pt-4 lg:px-8 w-full">
                <div class="rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-xs font-semibold text-rose-800 shadow-xs">
                    <ul class="list-disc list-inside space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <!-- Main Layout: Katalog Data Barang & Rincian Transaksi -->
        <main class="mx-auto grid max-w-7xl flex-1 w-full gap-6 px-6 py-6 lg:grid-cols-[minmax(0,1fr)_390px] lg:px-8">
            <!-- Kolom Kiri: Barcode Search, Kelompok Barang Chips & Grid Data Barang -->
            <section class="flex flex-col gap-4">
                <!-- 1. Kolom Input Scan Barcode & Pencarian Cerdas -->
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="relative">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5">
                            <svg class="h-5 w-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path>
                            </svg>
                        </div>
                        <input 
                            type="text" 
                            x-ref="barcodeInput"
                            x-model="searchQuery" 
                            @keydown.enter.prevent="handleScanOrSearch()"
                            placeholder="Cari nama, SKU, atau kategori — atau scan barcode (Enter)" 
                            class="block w-full rounded-xl border border-slate-300 bg-slate-50/50 py-3 pl-11 pr-24 text-sm font-medium shadow-inner focus:border-indigo-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                            autofocus
                        >
                        <div class="absolute inset-y-0 right-0 flex items-center pr-2">
                            <span class="rounded bg-slate-200 px-2 py-0.5 text-[10px] font-mono font-semibold text-slate-600">Enter = Tambah</span>
                        </div>
                    </div>

                    <div class="mt-3 flex flex-col gap-1.5 sm:flex-row sm:items-center sm:justify-between">
                        <label for="pos-price-filter" class="text-[11px] font-bold uppercase tracking-wider text-slate-600">
                            Filter harga
                        </label>
                        <select
                            id="pos-price-filter"
                            x-model="customerGroupId"
                            @change="onCustomerGroupChange()"
                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-800 shadow-xs focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 sm:max-w-xs"
                        >
                            <option value="">Harga Ecer</option>
                            <template x-for="g in customerGroups" :key="'price-filter-' + g.id">
                                <option :value="g.id" x-text="priceTierLabel(g)"></option>
                            </template>
                        </select>
                    </div>
                    <p class="mt-1.5 text-[11px] text-slate-500">
                        Pilih kategori harga saat pembeli menanyakan harga produk. Harga di katalog dan keranjang mengikuti pilihan ini.
                    </p>

                    <!-- Notifikasi Flash Sukses Scan Barcode -->
                    <div 
                        x-show="scanNotification" 
                        x-transition 
                        x-text="scanNotification" 
                        class="mt-2 rounded-lg bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 flex items-center gap-1.5"
                    ></div>
                </div>

                <!-- 2. Tab / Chips Filter Kelompok Barang -->
                <div class="flex items-center gap-2 overflow-x-auto pb-1">
                    <button 
                        type="button" 
                        @click="selectedCategory = null" 
                        class="whitespace-nowrap rounded-xl px-4 py-2 text-xs font-semibold shadow-sm transition"
                        :class="selectedCategory === null ? 'bg-indigo-600 text-white shadow-indigo-200' : 'bg-white text-slate-700 hover:bg-slate-50 border border-slate-200'"
                    >
                        Semua Kelompok Barang (<span x-text="products.length"></span>)
                    </button>
                    <template x-for="cat in categories" :key="cat.id">
                        <button 
                            type="button" 
                            @click="selectedCategory = cat.id" 
                            class="whitespace-nowrap rounded-xl px-4 py-2 text-xs font-semibold shadow-sm transition"
                            :class="selectedCategory === cat.id ? 'bg-indigo-600 text-white shadow-indigo-200' : 'bg-white text-slate-700 hover:bg-slate-50 border border-slate-200'"
                        >
                            <span x-text="cat.name"></span>
                            <span class="ml-1 opacity-75" x-text="'(' + getCategoryCount(cat) + ')'"></span>
                        </button>
                    </template>
                </div>

                <!-- 3. Grid Data Barang -->
                <div class="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-3">
                    <template x-for="product in filteredProducts" :key="product.id">
                        <button 
                            type="button" 
                            :id="'btn-product-' + product.id"
                            :data-product-id="product.id"
                            @click="addToCart(product)" 
                            :disabled="product.stock < 1"
                            class="group btn-add-product flex min-h-[140px] flex-col justify-between rounded-2xl border border-slate-200 bg-white p-4 text-left shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-400 hover:shadow-md disabled:cursor-not-allowed"
                            :class="product.stock < 1 ? 'bg-slate-50/70 border-slate-200' : ''"
                        >
                            <div>
                                <div class="flex items-start justify-between gap-2">
                                    <span class="font-mono text-[11px] font-semibold text-indigo-700" x-html="highlight(product.sku)"></span>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600" x-text="product.category?.name || 'Umum'"></span>
                                </div>
                                <h3 class="mt-2 font-bold leading-5 text-slate-900 line-clamp-2" x-html="highlight(product.name)"></h3>
                            </div>

                            <div class="mt-3 flex items-end justify-between gap-2 border-t border-slate-100 pt-2.5">
                                <div>
                                    <p class="text-[10px] font-bold uppercase tracking-wide" :class="customerGroupId ? 'text-emerald-700' : 'text-slate-400'" x-text="activePriceLabel()"></p>
                                    <div class="flex items-baseline gap-1.5 flex-wrap">
                                        <template x-if="product.original_selling_price && product.selling_price < product.original_selling_price">
                                            <span class="text-xs line-through text-slate-400 font-mono" x-text="formatRupiah(product.original_selling_price)"></span>
                                        </template>
                                        <p class="text-base font-black text-slate-900" :class="product.original_selling_price && product.selling_price < product.original_selling_price ? 'text-emerald-700' : ''" x-text="formatRupiah(product.selling_price)"></p>
                                    </div>
                                    <p 
                                        class="text-[11px] font-semibold"
                                        :class="product.stock > 5 ? 'text-slate-500' : (product.stock > 0 ? 'text-amber-600 font-bold' : 'text-rose-600 font-bold')"
                                        x-text="product.stock > 0 ? ('Stok: ' + product.stock) : 'Stok Habis'"
                                    ></p>
                                </div>
                                <span 
                                    class="rounded-lg px-2.5 py-1.5 text-xs font-semibold transition"
                                    :class="product.stock > 0 ? 'bg-slate-900 text-white group-hover:bg-indigo-600' : 'bg-slate-200 text-slate-400 cursor-not-allowed'"
                                    x-text="product.stock > 0 ? '+ Tambah' : 'Habis'"
                                >
                                </span>
                            </div>

                            <!-- Informasi Ketersediaan Lintas Cabang jika stok lokal habis -->
                            <template x-if="product.stock <= 0">
                                <div class="mt-2.5 w-full rounded-xl border p-2 text-[11px] leading-snug"
                                     :class="product.other_branch_stock && product.other_branch_stock.length > 0 ? 'border-amber-200 bg-amber-50/80 text-amber-900' : 'border-slate-200 bg-slate-100 text-slate-500'">
                                    <template x-if="product.other_branch_stock && product.other_branch_stock.length > 0">
                                        <p class="font-medium">
                                            <span>📍 Tersedia di: </span>
                                            <span class="font-bold" x-text="formatOtherBranchStock(product.other_branch_stock)"></span>
                                        </p>
                                    </template>
                                    <template x-if="!product.other_branch_stock || product.other_branch_stock.length === 0">
                                        <p class="font-semibold text-rose-600">
                                            ❌ Habis di seluruh cabang
                                        </p>
                                    </template>
                                </div>
                            </template>
                        </button>
                    </template>
                </div>

                <!-- Empty state jika tidak ada produk yang cocok -->
                <div x-show="filteredProducts.length === 0" class="rounded-2xl border border-slate-200 bg-white p-10 text-center">
                    <p class="font-bold text-slate-700">Data Barang Tidak Ditemukan</p>
                    <p class="mt-1 text-xs text-slate-500">Coba ubah kata kunci pencarian atau pilih kelompok barang lain.</p>
                </div>
            </section>

            <!-- Kolom Kanan: Rincian Transaksi (Cart Aside) -->
            <aside class="flex flex-col h-fit rounded-2xl border border-slate-200 bg-white shadow-sm lg:sticky lg:top-6">
                <!-- Header Rincian Transaksi -->
                <div class="border-b border-slate-200 px-5 py-4 flex items-center justify-between">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Rincian Transaksi</h2>
                        <p class="text-xs text-slate-500" x-text="totalItems + ' item barang'"></p>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <button
                            type="button"
                            x-show="heldSales.length > 0"
                            x-cloak
                            @click="heldListOpen = true"
                            class="relative inline-flex items-center gap-1 rounded-lg border border-amber-300 bg-amber-50 px-2.5 py-1 text-xs font-bold text-amber-800 hover:bg-amber-100"
                            title="Lihat transaksi yang ditunda"
                        >
                            Tertunda
                            <span class="rounded-full bg-amber-500 px-1.5 text-[10px] text-white" x-text="heldSales.length"></span>
                        </button>
                        <button
                            type="button"
                            x-show="cart.length > 0"
                            x-cloak
                            @click="holdCurrentSale()"
                            class="rounded-lg border border-sky-300 bg-sky-50 px-2.5 py-1 text-xs font-bold text-sky-800 hover:bg-sky-100"
                            title="Simpan transaksi ini sementara untuk melayani pembeli lain"
                        >
                            Tunda
                        </button>
                        <button 
                            type="button" 
                            x-show="cart.length > 0" 
                            @click="clearCart()" 
                            class="text-xs font-semibold text-rose-600 hover:underline"
                        >
                            Kosongkan
                        </button>
                    </div>
                </div>

                <!-- Dropdown Tipe Pelanggan (Customer Groups: Umum, Petani, Retailer) -->
                <div class="p-3.5 bg-slate-50/90 border-b border-slate-200">
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="pos-customer-group-select" class="text-[11px] font-bold uppercase tracking-wider text-slate-700 flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span>Tipe Pelanggan (Tingkat Harga)</span>
                        </label>
                        <span 
                            x-show="customerGroupId" 
                            x-text="customerGroupName"
                            class="rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300 px-2 py-0.5 text-[10px] font-bold"
                        ></span>
                    </div>
                    <select 
                        id="pos-customer-group-select"
                        x-model="customerGroupId" 
                        @change="onCustomerGroupChange()"
                        class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-800 shadow-xs focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                    >
                        <option value="">Harga Ecer</option>
                        <template x-for="g in customerGroups" :key="g.id">
                            <option :value="g.id" x-text="g.name"></option>
                        </template>
                    </select>
                </div>

                <!-- Dropdown Pemilihan Pelanggan (Tiering Harga) & Tombol Tambah Pelanggan Cepat -->
                <div class="p-3.5 bg-slate-50/90 border-b border-slate-200">
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="pos-customer-select" class="text-[11px] font-bold uppercase tracking-wider text-slate-700 flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                            </svg>
                            <span>Pilih Pelanggan Terdaftar</span>
                        </label>
                        <button 
                            type="button" 
                            @click="openCustomerModal()" 
                            class="inline-flex items-center gap-1 text-[11px] font-bold text-indigo-600 hover:text-indigo-800 hover:underline"
                            title="Daftarkan pelanggan baru langsung dari kasir"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                            + Pelanggan Baru
                        </button>
                    </div>
                    <div class="relative" @click.away="customerOpen = false">
                        <input
                            id="pos-customer-select"
                            type="text"
                            x-model="customerQuery"
                            @input="onCustomerQuery()"
                            @focus="openCustomerList(); $event.target.select()"
                            @click="openCustomerList()"
                            @keydown.arrow-down.prevent="moveCustomer(1)"
                            @keydown.arrow-up.prevent="moveCustomer(-1)"
                            @keydown.enter.prevent="confirmCustomer()"
                            @keydown.escape="customerOpen = false"
                            autocomplete="off"
                            placeholder="Ketik nama atau telepon pelanggan"
                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-800 shadow-xs focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                        >
                        <button
                            type="button"
                            x-show="customerId"
                            @click="clearCustomer()"
                            class="absolute inset-y-0 right-2 text-[10px] font-bold text-slate-400 hover:text-rose-600"
                        >hapus</button>
                        <div
                            x-show="customerOpen"
                            x-cloak
                            class="absolute z-30 mt-1 max-h-60 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white py-1 shadow-xl"
                        >
                            <template x-for="(customer, resultIndex) in customerResults()" :key="customer.id">
                                <button
                                    type="button"
                                    data-customer-option
                                    @mouseenter="customerActive = resultIndex"
                                    @click="chooseCustomer(customer)"
                                    :class="resultIndex === customerActive ? 'bg-indigo-50' : ''"
                                    class="block w-full px-3 py-2 text-left hover:bg-indigo-50"
                                >
                                    <span class="block text-xs font-bold text-slate-900" x-text="customer.name"></span>
                                    <span class="block text-[10px] text-slate-500">
                                        <span x-text="customer.phone || 'tanpa telepon'"></span>
                                        <span> · </span>
                                        <span x-text="customer.branch?.name || 'tanpa cabang'"></span>
                                        <template x-if="customer.customer_group?.name">
                                            <span x-text="' · ' + customer.customer_group.name"></span>
                                        </template>
                                    </span>
                                </button>
                            </template>
                            <p x-show="customerResults().length === 0" class="px-3 py-2 text-xs text-slate-500" x-text="(customers || []).length === 0 ? 'Belum ada pelanggan terdaftar. Gunakan + Pelanggan Baru.' : 'Pelanggan tidak ditemukan. Gunakan + Pelanggan Baru.'"></p>
                        </div>
                    </div>
                </div>

                <!-- Status Overlay / Alert saat Rekalkulasi Harga Keranjang -->
                <div 
                    x-show="isRecalculatingCart" 
                    x-cloak
                    class="bg-amber-50 border-b border-amber-200 px-4 py-2 text-amber-800 text-xs flex items-center justify-between animate-pulse"
                >
                    <div class="flex items-center gap-2">
                        <svg class="animate-spin h-3.5 w-3.5 text-amber-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span class="font-bold text-[11px]">Memperbarui harga keranjang...</span>
                    </div>
                    <span class="text-[10px] text-amber-700 font-mono">Tier Sync</span>
                </div>

                <!-- Daftar Item di Rincian Transaksi -->
                <div class="max-h-[min(52vh,480px)] overflow-y-auto px-5 divide-y divide-slate-100">
                    <template x-if="cart.length === 0">
                        <div class="py-12 text-center text-slate-400">
                            <svg class="mx-auto h-10 w-10 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"></path>
                            </svg>
                            <p class="mt-2 text-sm font-semibold text-slate-600">Rincian Transaksi Masih Kosong</p>
                            <p class="text-xs text-slate-400">Cari nama atau scan barcode untuk menambah barang.</p>
                        </div>
                    </template>

                    <template x-for="item in cart" :key="item.product.id">
                        <div class="py-3.5 flex gap-3 items-center">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-xs font-bold text-slate-900" x-text="item.product.name"></p>
                                
                                <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                    <template x-if="item.price < item.base_price">
                                        <div class="flex items-center gap-1">
                                            <span class="line-through text-slate-400 text-[10px] font-mono" x-text="formatRupiah(item.base_price)"></span>
                                            <span class="text-xs font-bold text-emerald-600 font-mono" x-text="formatRupiah(item.price) + ' /pcs'"></span>
                                            <span 
                                                class="rounded bg-emerald-100 text-emerald-800 text-[9px] font-bold px-1.5 py-0.5 border border-emerald-200" 
                                                x-text="customerGroupName ? 'Harga Khusus ' + customerGroupName : 'Harga Khusus'"
                                            ></span>
                                        </div>
                                    </template>
                                    <template x-if="item.price >= item.base_price">
                                        <p class="text-[11px] text-slate-500 font-mono" x-text="formatRupiah(item.price) + ' /pcs'"></p>
                                    </template>
                                </div>

                                <div class="mt-2 flex items-center gap-1.5">
                                    <button 
                                        type="button" 
                                        @click="changeQuantity(item.product.id, -1)" 
                                        class="h-6 w-6 rounded-md border border-slate-300 bg-slate-50 text-slate-700 hover:bg-slate-200 font-bold text-xs"
                                    >-</button>
                                    <input
                                        type="number"
                                        min="0.001"
                                        step="0.001"
                                        inputmode="decimal"
                                        :value="item.quantity"
                                        @change="setQuantity(item.product.id, $event.target.value)"
                                        class="w-14 rounded-md border border-slate-300 bg-white text-center text-xs font-bold font-mono"
                                        :aria-label="'Jumlah ' + item.product.name"
                                    >
                                    <button 
                                        type="button" 
                                        @click="changeQuantity(item.product.id, 1)" 
                                        class="h-6 w-6 rounded-md border border-slate-300 bg-slate-50 text-slate-700 hover:bg-slate-200 font-bold text-xs"
                                    >+</button>
                                    <button
                                        type="button"
                                        @click="toggleItemDiscount(item)"
                                        :aria-expanded="item.showDiscount ? 'true' : 'false'"
                                        class="ml-1 rounded-md border px-2 h-6 text-[10px] font-bold transition"
                                        :class="lineDiscount(item) > 0 ? 'border-rose-300 bg-rose-50 text-rose-700' : 'border-slate-300 bg-white text-slate-600 hover:bg-slate-100'"
                                        x-text="lineDiscount(item) > 0 ? 'Diskon ✓' : '+ Diskon'"
                                    ></button>
                                </div>

                                <div x-show="item.showDiscount" x-cloak class="mt-2 flex items-center gap-1.5">
                                    <div class="inline-flex overflow-hidden rounded-md border border-rose-300 text-[10px] font-bold">
                                        <button
                                            type="button"
                                            @click="setItemDiscountMode(item, 'rp')"
                                            class="px-2 py-1 transition"
                                            :class="item.discountMode === 'rp' ? 'bg-rose-600 text-white' : 'bg-white text-rose-700 hover:bg-rose-50'"
                                        >Rp</button>
                                        <button
                                            type="button"
                                            @click="setItemDiscountMode(item, 'pct')"
                                            class="px-2 py-1 transition"
                                            :class="item.discountMode === 'pct' ? 'bg-rose-600 text-white' : 'bg-white text-rose-700 hover:bg-rose-50'"
                                        >%</button>
                                    </div>
                                    <input
                                        type="number"
                                        min="0"
                                        step="any"
                                        :max="item.discountMode === 'pct' ? 100 : item.price * item.quantity"
                                        x-model.number="item.discountValue"
                                        @input="clampItemDiscount(item)"
                                        :aria-label="'Diskon untuk ' + item.product.name"
                                        placeholder="0"
                                        class="w-24 rounded-md border border-rose-300 bg-white px-2 py-1 text-xs font-bold text-rose-900 focus:border-rose-500 focus:outline-none focus:ring-1 focus:ring-rose-500"
                                    >
                                    <template x-if="lineDiscount(item) > 0">
                                        <span class="text-[10px] font-bold text-rose-600 font-mono" x-text="'- ' + formatRupiah(lineDiscount(item))"></span>
                                    </template>
                                </div>
                            </div>

                            <div class="text-right">
                                <template x-if="lineDiscount(item) > 0">
                                    <p class="text-[10px] text-slate-400 line-through font-mono" x-text="formatRupiah(item.price * item.quantity)"></p>
                                </template>
                                <p class="text-xs font-black text-slate-900 font-mono" x-text="formatRupiah(lineNet(item))"></p>
                                <button 
                                    type="button" 
                                    @click="removeFromCart(item.product.id)" 
                                    class="mt-2 text-[11px] font-semibold text-rose-600 hover:underline"
                                >
                                    Hapus
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Ringkasan & Tombol Pembayaran -->
                <div class="border-t border-slate-200 bg-slate-50/70 p-5 rounded-b-2xl space-y-3">
                    <!-- Subtotal Items -->
                    <div class="flex items-center justify-between text-xs text-slate-600">
                        <span>Subtotal:</span>
                        <span class="font-bold text-slate-800 font-mono" x-text="formatRupiah(subtotal)"></span>
                    </div>
                    <template x-if="itemDiscountTotal > 0">
                        <div class="flex items-center justify-between text-xs text-rose-600">
                            <span>Diskon Produk:</span>
                            <span class="font-bold font-mono" x-text="'- ' + formatRupiah(itemDiscountTotal)"></span>
                        </div>
                    </template>

                    <!-- Input Diskon Nominal (Diskon Kekeluargaan Kasir) -->
                    <div class="rounded-xl border border-rose-200 bg-rose-50/50 p-2.5">
                        <div class="flex items-center justify-between mb-1">
                            <label for="pos-discount-input" class="text-[11px] font-bold text-rose-800 flex items-center gap-1">
                                <svg class="w-3.5 h-3.5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                                </svg>
                                <span>Diskon Transaksi (Rp)</span>
                            </label>
                            <span class="text-[10px] text-rose-500 font-semibold">Potongan Langsung</span>
                        </div>
                        <div class="relative">
                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                                <span class="text-xs font-bold text-rose-400">Rp</span>
                            </div>
                            <input 
                                type="number" 
                                id="pos-discount-input"
                                min="0" 
                                :max="netSubtotal"
                                step="any"
                                x-model.number="discountAmount" 
                                @input="validateDiscount()"
                                placeholder="0" 
                                class="w-full rounded-lg border border-rose-300 bg-white pl-8 pr-3 py-1.5 text-xs font-bold text-rose-900 focus:border-rose-500 focus:outline-none focus:ring-1 focus:ring-rose-500"
                            >
                        </div>
                        <template x-if="discountAmount > 0">
                            <p class="text-[10px] text-rose-600 font-medium mt-1 flex justify-between">
                                <span>Potongan:</span>
                                <span class="font-bold font-mono" x-text="'- ' + formatRupiah(discountAmount)"></span>
                            </p>
                        </template>
                    </div>

                    <!-- Grand Total Display -->
                    <div class="border-t border-slate-200 pt-2 flex items-baseline justify-between">
                        <span class="text-sm font-semibold text-slate-700">Total Akhir:</span>
                        <span class="text-2xl font-black text-indigo-900 font-mono" x-text="formatRupiah(grandTotal)"></span>
                    </div>

                    <button 
                        type="button" 
                        id="btn-open-payment"
                        @click="openPaymentModal()" 
                        :disabled="cart.length === 0 || isRecalculatingCart"
                        class="mt-2 w-full rounded-xl bg-indigo-600 py-3.5 text-center text-sm font-bold text-white shadow-lg shadow-indigo-600/30 transition hover:bg-indigo-500 disabled:cursor-not-allowed disabled:bg-slate-300 disabled:shadow-none"
                    >
                        Pembayaran (F9) →
                    </button>
                </div>
            </aside>
        </main>

        <!-- ======================================================== -->
        <!-- MODAL 1: PEMBAYARAN & KALKULASI KEMBALIAN (CHECKOUT)    -->
        <!-- ======================================================== -->
        <div 
            x-show="paymentModalOpen" 
            x-cloak 
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm"
        >
            <div 
                class="relative w-full max-w-lg overflow-hidden rounded-2xl bg-white shadow-2xl"
                @click.away="paymentModalOpen = false"
            >
                <!-- Header Modal Pembayaran -->
                <div class="bg-indigo-600 px-6 py-4 text-white flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-indigo-200">Penjualan Kasir</p>
                        <h2 class="text-lg font-bold">Pembayaran</h2>
                    </div>
                    <button type="button" @click="paymentModalOpen = false" class="text-white hover:text-indigo-200 text-xl font-bold">&times;</button>
                </div>

                <div class="p-6 space-y-5">
                    <!-- Total Akhir Display -->
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-2">
                        <div class="flex items-center justify-between text-xs text-slate-600">
                            <span>Subtotal Barang:</span>
                            <span class="font-bold text-slate-800 font-mono" x-text="formatRupiah(subtotal)"></span>
                        </div>
                        <template x-if="itemDiscountTotal > 0">
                            <div class="flex items-center justify-between text-xs text-rose-600">
                                <span>Diskon Produk:</span>
                                <span class="font-bold font-mono" x-text="'- ' + formatRupiah(itemDiscountTotal)"></span>
                            </div>
                        </template>
                        <template x-if="discountAmount > 0">
                            <div class="flex items-center justify-between text-xs text-rose-600">
                                <span>Diskon Transaksi:</span>
                                <span class="font-bold font-mono" x-text="'- ' + formatRupiah(discountAmount)"></span>
                            </div>
                        </template>
                        <div class="flex items-center justify-between border-t border-slate-200 pt-2">
                            <span class="text-sm font-bold text-slate-700">Total Akhir:</span>
                            <span class="text-2xl font-black text-indigo-700 font-mono" x-text="formatRupiah(grandTotal)"></span>
                        </div>
                    </div>

                    <!-- Metode Pembayaran -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Metode Pembayaran</label>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <button 
                                type="button" 
                                @click="paymentMethod = 'cash'" 
                                class="rounded-lg border py-2 text-xs font-bold transition"
                                :class="paymentMethod === 'cash' ? 'border-indigo-600 bg-indigo-50 text-indigo-700' : 'border-slate-200 text-slate-600 hover:bg-slate-50'"
                            >
                                💵 Tunai
                            </button>
                            <button 
                                type="button" 
                                @click="paymentMethod = 'qris'; cashTendered = grandTotal" 
                                class="rounded-lg border py-2 text-xs font-bold transition"
                                :class="paymentMethod === 'qris' ? 'border-indigo-600 bg-indigo-50 text-indigo-700' : 'border-slate-200 text-slate-600 hover:bg-slate-50'"
                            >
                                📱 QRIS
                            </button>
                            <button 
                                type="button" 
                                @click="paymentMethod = 'transfer'; cashTendered = grandTotal" 
                                class="rounded-lg border py-2 text-xs font-bold transition"
                                :class="paymentMethod === 'transfer' ? 'border-indigo-600 bg-indigo-50 text-indigo-700' : 'border-slate-200 text-slate-600 hover:bg-slate-50'"
                            >
                                💳 Transfer
                            </button>
                            <button 
                                type="button" 
                                id="btn-payment-tempo"
                                @click="paymentMethod = 'tempo'; cashTendered = 0" 
                                class="rounded-lg border py-2 text-xs font-bold transition flex items-center justify-center gap-1"
                                :class="paymentMethod === 'tempo' ? 'border-amber-600 bg-amber-50 text-amber-800 ring-2 ring-amber-500/20' : 'border-amber-300 bg-amber-50/50 text-amber-700 hover:bg-amber-100'"
                            >
                                <span>⏳ Tempo penuh</span>
                            </button>
                            <button
                                type="button"
                                id="btn-payment-partial-tempo"
                                @click="selectPartialTempoPayment()"
                                class="rounded-lg border py-2 text-xs font-bold transition flex items-center justify-center gap-1"
                                :class="paymentMethod === 'partial_tempo' ? 'border-amber-600 bg-amber-50 text-amber-800 ring-2 ring-amber-500/20' : 'border-amber-200 bg-amber-50/40 text-amber-800 hover:bg-amber-100'"
                            >
                                <span>💰 Sebagian bayar</span>
                            </button>
                            <button
                                type="button"
                                id="btn-payment-split-cash-transfer"
                                @click="selectSplitCashTransferPayment()"
                                class="rounded-lg border py-2 text-xs font-bold transition"
                                :class="paymentMethod === 'split_cash_transfer' ? 'border-indigo-600 bg-indigo-50 text-indigo-700' : 'border-slate-200 text-slate-600 hover:bg-slate-50'"
                            >
                                💵+💳 Tunai + Transfer
                            </button>
                        </div>

                        <!-- Template Khusus Metode Pembayaran Tempo / Piutang -->
                        <template x-if="isCreditPaymentMethod()">
                            <div class="mt-3.5 space-y-3 rounded-xl border border-amber-200 bg-amber-50/60 p-3.5 text-xs transition duration-200">
                                <!-- Alert Peringatan jika Belum Memilih Pelanggan -->
                                <template x-if="!selectedCustomer">
                                    <div class="rounded-lg border border-rose-300 bg-rose-50 p-2.5 text-xs font-bold text-rose-800 flex items-center gap-2 shadow-xs">
                                        <svg class="h-4 w-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                        </svg>
                                        <span>Transaksi tempo wajib memilih Pelanggan terdaftar!</span>
                                    </div>
                                </template>

                                <!-- Input Tanggal Jatuh Tempo -->
                                <div>
                                    <label for="pos-due-date" class="block font-bold text-slate-800 mb-1 flex items-center gap-1">
                                        <span>Tanggal Jatuh Tempo</span>
                                        <span class="text-rose-600 font-black">* (Wajib)</span>
                                    </label>
                                    <input 
                                        type="date" 
                                        id="pos-due-date" 
                                        x-model="dueDate" 
                                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-800 shadow-xs focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                                    >
                                </div>

                                <!-- Teks Panduan Uang Muka (DP) -->
                                <div class="rounded-lg bg-amber-100/80 p-2 text-[11px] font-medium text-amber-900 border border-amber-200/80 flex items-start gap-1.5">
                                    <svg class="h-3.5 w-3.5 text-amber-700 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    <span
                                        x-text="paymentMethod === 'partial_tempo'
                                            ? 'Isi nominal yang dibayar tunai sekarang. Sisanya otomatis menjadi piutang (wajib ada pelanggan & tanggal jatuh tempo).'
                                            : 'Nominal uang tunai yang diisi di atas akan dihitung sebagai Uang Muka (DP). Isi 0 jika full piutang.'"
                                    ></span>
                                </div>
                            </div>
                        </template>

                        <template x-if="paymentMethod === 'split_cash_transfer'">
                            <div class="mt-3.5 space-y-3 rounded-xl border border-indigo-200 bg-indigo-50/50 p-3.5 text-xs">
                                <div>
                                    <label for="input-cash-paid-split" class="block font-bold text-slate-800 mb-1">Nominal tunai (Rp)</label>
                                    <input
                                        type="number"
                                        id="input-cash-paid-split"
                                        x-model.number="cashPaidAmount"
                                        min="0"
                                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-mono font-bold text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                                    >
                                </div>
                                <div>
                                    <label for="input-transfer-paid-split" class="block font-bold text-slate-800 mb-1">Nominal transfer (Rp)</label>
                                    <input
                                        type="number"
                                        id="input-transfer-paid-split"
                                        x-model.number="transferPaidAmount"
                                        min="0"
                                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-mono font-bold text-slate-900 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                                    >
                                </div>
                                <div class="flex items-center justify-between rounded-lg border border-slate-200 bg-white px-3 py-2 font-semibold text-slate-700">
                                    <span>Total tunai + transfer</span>
                                    <span class="font-mono text-indigo-700" x-text="formatRupiah(splitPaymentTotal)"></span>
                                </div>
                                <p class="text-[11px] text-rose-700 font-semibold" x-show="!splitPaymentBalanced()" x-text="'Kurang / lebih: ' + formatRupiah(splitPaymentDiff)"></p>
                            </div>
                        </template>
                    </div>

                    <!-- Input Tunai / Bayar -->
                    <div x-show="paymentMethod !== 'split_cash_transfer'">
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5" x-text="isCreditPaymentMethod() ? (paymentMethod === 'partial_tempo' ? 'Bayar sekarang (Rp)' : 'Uang Muka / DP (Rp)') : 'Tunai / Bayar (Rp)'">Tunai / Bayar (Rp)</label>
                        <input 
                            type="number" 
                            id="input-cash-tendered"
                            x-ref="cashInput"
                            x-model.number="cashTendered" 
                            placeholder="0"
                            class="block w-full rounded-xl border border-slate-300 p-3 text-xl font-bold font-mono text-slate-900 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
                        >

                        <!-- Tombol Nominal Cepat -->
                        <div class="mt-2.5 flex flex-wrap gap-2" x-show="!isCreditPaymentMethod()">
                            <button 
                                type="button" 
                                id="btn-uang-pas"
                                @click="setCash(grandTotal)" 
                                class="rounded-lg border border-slate-300 bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-800 hover:bg-slate-200"
                            >
                                Uang Pas
                            </button>
                            <button 
                                type="button" 
                                @click="setCash(10000)" 
                                x-show="grandTotal <= 10000"
                                class="rounded-lg border border-slate-300 bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-800 hover:bg-slate-200"
                            >
                                10.000
                            </button>
                            <button 
                                type="button" 
                                @click="setCash(20000)" 
                                x-show="grandTotal <= 20000"
                                class="rounded-lg border border-slate-300 bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-800 hover:bg-slate-200"
                            >
                                20.000
                            </button>
                            <button 
                                type="button" 
                                @click="setCash(50000)" 
                                x-show="grandTotal <= 50000"
                                class="rounded-lg border border-slate-300 bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-800 hover:bg-slate-200"
                            >
                                50.000
                            </button>
                            <button 
                                type="button" 
                                @click="setCash(100000)" 
                                class="rounded-lg border border-slate-300 bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-800 hover:bg-slate-200"
                            >
                                100.000
                            </button>
                            <button 
                                type="button" 
                                @click="setCash(nextRoundUpNominal(grandTotal))" 
                                x-show="nextRoundUpNominal(grandTotal) > grandTotal"
                                class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-bold text-indigo-700 hover:bg-indigo-100"
                            >
                                <span x-text="formatRupiah(nextRoundUpNominal(grandTotal))"></span>
                            </button>
                        </div>
                    </div>

                    <!-- Kalkulasi Kembalian -->
                    <div 
                        class="rounded-xl p-4 transition"
                        :class="{
                            'bg-emerald-50 border border-emerald-200': paymentSummaryPositive(),
                            'bg-rose-50 border border-rose-200': !paymentSummaryPositive()
                        }"
                    >
                        <div class="flex items-center justify-between">
                            <span 
                                class="text-xs font-bold uppercase tracking-wider"
                                :class="paymentSummaryPositive() ? 'text-emerald-800' : 'text-rose-800'"
                            >
                                <span x-show="isCreditPaymentMethod()">Sisa Piutang:</span>
                                <span x-show="paymentMethod === 'split_cash_transfer'">Selisih total:</span>
                                <span x-show="!isCreditPaymentMethod() && paymentMethod !== 'split_cash_transfer' && changeDue >= 0">Kembalian:</span>
                                <span x-show="!isCreditPaymentMethod() && paymentMethod !== 'split_cash_transfer' && changeDue < 0">Kekurangan Bayar:</span>
                            </span>
                            <span 
                                class="text-xl font-black font-mono"
                                :class="paymentSummaryPositive() ? 'text-emerald-700' : 'text-rose-700'"
                                x-text="formatRupiah(paymentSummaryAmount())"
                            ></span>
                        </div>
                    </div>

                    <!-- Error Alert -->
                    <div x-show="checkoutError" class="rounded-lg bg-rose-50 p-3 text-xs font-semibold text-rose-700" x-text="checkoutError"></div>
                </div>

                <!-- Footer Modal -->
                <div class="border-t border-slate-100 bg-slate-50 px-6 py-4 flex items-center justify-end gap-3">
                    <button 
                        type="button" 
                        @click="paymentModalOpen = false" 
                        class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-100"
                    >
                        Batal
                    </button>
                    <button 
                        type="button" 
                        id="btn-process-checkout"
                        @click="processCheckout()" 
                        :disabled="loading || receiptOpen || cart.length === 0 || !canSubmitCheckout()"
                        class="rounded-xl bg-indigo-600 px-6 py-2.5 text-xs font-bold text-white shadow-md transition hover:bg-indigo-500 disabled:cursor-not-allowed disabled:bg-slate-300"
                    >
                        <span x-show="!loading">Selesaikan & Cetak Faktur →</span>
                        <span x-show="loading">Memproses...</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL 2: SUKSES TRANSAKSI & PILIHAN CETAK STRUK THERMAL -->
        <!-- ======================================================== -->
        <div 
            id="modal-receipt"
            x-show="receiptOpen || showReceiptModal" 
            x-cloak 
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm"
        >
            <div class="relative w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="bg-emerald-600 px-6 py-4 text-white text-center">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-white/20">
                        <svg class="h-6 w-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path>
                        </svg>
                    </div>
                    <h2 class="mt-2 text-lg font-bold">Transaksi Berhasil!</h2>
                    <p class="text-xs text-emerald-100 font-mono" x-text="'No. Faktur: ' + lastReceiptNumber"></p>
                </div>

                <div class="p-6 space-y-4 text-sm">
                    <div class="rounded-xl border border-slate-100 bg-slate-50 p-3.5 space-y-2">
                        <div class="flex justify-between text-slate-600">
                            <span>Total Akhir:</span>
                            <span class="font-bold text-slate-900" x-text="formatRupiah(lastSaleTotal)"></span>
                        </div>
                        <template x-if="lastPaymentMethod === 'tempo' || lastPaymentMethod === 'partial_tempo'">
                            <div class="space-y-2">
                                <div class="flex justify-between text-slate-600">
                                    <span>Uang Muka (DP):</span>
                                    <span class="font-mono text-slate-800" x-text="formatRupiah(lastDownPayment)"></span>
                                </div>
                                <div class="flex justify-between text-amber-700 font-bold border-t border-slate-200 pt-1.5">
                                    <span>Sisa Piutang:</span>
                                    <span class="font-mono text-base" x-text="formatRupiah(Math.max(0, lastSaleTotal - lastDownPayment))"></span>
                                </div>
                            </div>
                        </template>
                        <template x-if="lastPaymentMethod === 'split_cash_transfer'">
                            <div class="space-y-2">
                                <div class="flex justify-between text-slate-600">
                                    <span>Tunai:</span>
                                    <span class="font-mono text-slate-800" x-text="formatRupiah(lastSplitCashPaid)"></span>
                                </div>
                                <div class="flex justify-between text-slate-600">
                                    <span>Transfer:</span>
                                    <span class="font-mono text-slate-800" x-text="formatRupiah(lastSplitTransferPaid)"></span>
                                </div>
                            </div>
                        </template>
                        <template x-if="lastPaymentMethod !== 'tempo' && lastPaymentMethod !== 'partial_tempo' && lastPaymentMethod !== 'split_cash_transfer'">
                            <div class="space-y-2">
                                <div class="flex justify-between text-slate-600">
                                    <span>Tunai / Bayar:</span>
                                    <span class="font-mono text-slate-800" x-text="formatRupiah(lastCashTendered)"></span>
                                </div>
                                <div class="flex justify-between text-emerald-700 font-bold border-t border-slate-200 pt-1.5">
                                    <span>Kembalian:</span>
                                    <span class="font-mono text-base" x-text="formatRupiah(lastChangeDue)"></span>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div class="space-y-3 rounded-xl border border-slate-200 bg-white p-3">
                        <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Format cetak</p>
                        <p class="text-[11px] text-slate-500">Pilihan disimpan di perangkat ini. Transaksi berikutnya mencetak otomatis dengan format terakhir.</p>

                        <fieldset class="space-y-2">
                            <legend class="text-[11px] font-semibold text-indigo-800">Printer thermal toko</legend>
                            <template x-for="opt in receiptPrintFormats.filter(o => o.group === 'thermal')" :key="opt.id">
                                <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-slate-100 px-2.5 py-2 hover:bg-slate-50">
                                    <input
                                        type="radio"
                                        name="receipt_print_format"
                                        class="mt-0.5"
                                        :value="opt.id"
                                        x-model="receiptPrintFormat"
                                        @change="persistReceiptPrintFormat()"
                                    />
                                    <span>
                                        <span class="block text-xs font-semibold text-slate-800" x-text="opt.label"></span>
                                        <span class="block text-[10px] text-slate-500" x-text="opt.hint"></span>
                                    </span>
                                </label>
                            </template>
                        </fieldset>

                        <fieldset class="space-y-2 border-t border-slate-100 pt-2">
                            <legend class="text-[11px] font-semibold text-slate-700">Printer rumahan / kantor</legend>
                            <template x-for="opt in receiptPrintFormats.filter(o => o.group === 'home')" :key="opt.id">
                                <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-slate-100 px-2.5 py-2 hover:bg-slate-50">
                                    <input
                                        type="radio"
                                        name="receipt_print_format"
                                        class="mt-0.5"
                                        :value="opt.id"
                                        x-model="receiptPrintFormat"
                                        @change="persistReceiptPrintFormat()"
                                    />
                                    <span>
                                        <span class="block text-xs font-semibold text-slate-800" x-text="opt.label"></span>
                                        <span class="block text-[10px] text-slate-500" x-text="opt.hint"></span>
                                    </span>
                                </label>
                            </template>
                        </fieldset>

                        <fieldset class="border-t border-slate-100 pt-2">
                            <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-slate-100 px-2.5 py-2 hover:bg-slate-50">
                                <input
                                    type="radio"
                                    name="receipt_print_format"
                                    class="mt-0.5"
                                    value="none"
                                    x-model="receiptPrintFormat"
                                    @change="persistReceiptPrintFormat()"
                                />
                                <span>
                                    <span class="block text-xs font-semibold text-slate-800">Tanpa cetak otomatis</span>
                                    <span class="block text-[10px] text-slate-500">Tampilkan modal saja; cetak manual lewat tombol di bawah.</span>
                                </span>
                            </label>
                        </fieldset>
                    </div>

                    <div class="grid grid-cols-2 gap-3 pt-1">
                        <button
                            type="button"
                            @click="printReceipt()"
                            class="flex items-center justify-center gap-1.5 rounded-xl border border-indigo-600 bg-indigo-50 py-3 text-xs font-bold text-indigo-700 shadow-sm transition hover:bg-indigo-100"
                        >
                            Cetak ulang
                        </button>
                        <button type="button" @click="resetAfterSale()" class="rounded-xl bg-indigo-600 py-3 text-xs font-bold text-white shadow-md transition hover:bg-indigo-500">
                            Transaksi Baru (Esc)
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL 3: PEMBLOKIR BUKA SHIFT KASIR (FULLSCREEN DIALOG) -->
        <!-- ======================================================== -->
        @if (! $hasActiveShift)
        <div 
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/85 backdrop-blur-md"
            aria-modal="true"
            role="dialog"
        >
            <div class="relative w-full max-w-lg overflow-hidden rounded-3xl bg-white shadow-2xl border border-slate-100 transition duration-200">
                <!-- Header Modal Buka Shift -->
                <div class="bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 px-8 py-7 text-white text-center">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-indigo-500/20 border border-indigo-400/30 text-indigo-400">
                        <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                        </svg>
                    </div>
                    <span class="mt-3 inline-block rounded-full bg-amber-400/20 px-3 py-0.5 text-[11px] font-bold text-amber-300 border border-amber-400/30 uppercase tracking-wider">
                        Sesi Kasir Terkunci
                    </span>
                    <h2 class="mt-2 text-xl font-bold tracking-tight">Buka Shift Kasir Baru</h2>
                    <p class="mt-1 text-xs text-slate-300 max-w-sm mx-auto">
                        Pilih laci Anda sendiri, lalu isi modal sesuai uang yang ada di laci itu. Dua kasir tidak memakai laci yang sama.
                    </p>
                </div>

                <!-- Form Buka Shift -->
                <form method="POST" action="{{ route('pos.shift.open') }}" class="p-8 space-y-5">
                    @csrf

                    @if ($errors->any())
                        <div class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs font-semibold text-rose-800">
                            <ul class="list-disc list-inside space-y-1">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    
                    <!-- Pilihan Mesin Kasir / Register -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">
                            Pilih Laci Anda <span class="text-rose-500">*</span>
                        </label>
                        <select 
                            name="cash_register_id" 
                            required
                            class="w-full rounded-xl border border-slate-300 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-900 focus:border-indigo-500 focus:bg-white focus:outline-hidden focus:ring-2 focus:ring-indigo-500/20"
                        >
                            @foreach ($registers as $register)
                                @php($busyShift = $openShifts[$register->id] ?? null)
                                <option value="{{ $register->id }}" @disabled($busyShift)>{{ $register->name }}{{ $busyShift ? ' — sedang dipakai '.($busyShift->user?->name ?? 'kasir lain') : ' — kosong, modal diisi sendiri' }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1.5 text-[11px] text-slate-500">Cabang {{ $operatingBranch->name ?? 'ini' }} punya tiga laci. Setiap kasir menyesuaikan modal awal lacinya sendiri.</p>
                    </div>

                    <!-- Input Modal Awal -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-700">
                                Modal Awal Kembalian (Rp) <span class="text-rose-500">*</span>
                            </label>
                            <span class="text-[11px] text-slate-500">Uang receh di laci</span>
                        </div>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 font-bold text-slate-400 text-sm">
                                Rp
                            </span>
                            <input 
                                type="text"
                                inputmode="numeric"
                                x-model="openingBalanceDisplay"
                                @input="updateOpeningBalance($event)"
                                placeholder="0"
                                required
                                autofocus
                                id="input-modal-awal"
                                class="w-full rounded-xl border border-slate-300 bg-white pl-12 pr-4 py-3.5 text-lg font-black font-mono text-slate-900 focus:border-indigo-500 focus:outline-hidden focus:ring-2 focus:ring-indigo-500/20"
                            />
                            <input type="hidden" name="opening_balance" :value="openingBalanceRaw" />
                        </div>

                        <!-- Shortcut Pilihan Cepat Modal Awal -->
                        <div class="mt-3 grid grid-cols-4 gap-2">
                            <button 
                                type="button" 
                                @click="setOpeningBalance(100000)" 
                                class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-1.5 text-center text-xs font-bold text-slate-700 hover:bg-indigo-50 hover:text-indigo-600 hover:border-indigo-200 transition"
                            >
                                100 rb
                            </button>
                            <button 
                                type="button" 
                                @click="setOpeningBalance(200000)" 
                                class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-1.5 text-center text-xs font-bold text-slate-700 hover:bg-indigo-50 hover:text-indigo-600 hover:border-indigo-200 transition"
                            >
                                200 rb
                            </button>
                            <button 
                                type="button" 
                                @click="setOpeningBalance(300000)" 
                                class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-1.5 text-center text-xs font-bold text-slate-700 hover:bg-indigo-50 hover:text-indigo-600 hover:border-indigo-200 transition"
                            >
                                300 rb
                            </button>
                            <button 
                                type="button" 
                                @click="setOpeningBalance(500000)" 
                                class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-1.5 text-center text-xs font-bold text-slate-700 hover:bg-indigo-50 hover:text-indigo-600 hover:border-indigo-200 transition"
                            >
                                500 rb
                            </button>
                        </div>
                    </div>

                    <!-- Tombol Submit -->
                    <div class="pt-2">
                        <button 
                            type="submit" 
                            id="btn-submit-buka-shift"
                            :disabled="openingBalanceRaw < 0"
                            class="w-full flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-6 py-3.5 text-sm font-bold text-white shadow-lg shadow-indigo-600/30 transition hover:bg-indigo-500 disabled:opacity-50"
                        >
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/></svg>
                            <span>Buka Sesi Shift Sekarang →</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        @if (session('success'))
            <div class="mx-auto max-w-7xl px-6 pt-3">
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-medium text-emerald-800">
                    {{ session('success') }}
                </div>
            </div>
        @endif
        @if (session('error'))
            <div class="mx-auto max-w-7xl px-6 pt-3">
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2 text-sm font-medium text-rose-800">
                    {{ session('error') }}
                </div>
            </div>
        @endif

        <!-- MODAL: CATAT PENGELUARAN KAS CABANG (KASIR) -->
        <div
            x-show="expenseModalOpen"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
        >
            <div class="relative w-full max-w-md overflow-hidden rounded-3xl bg-white shadow-2xl border border-slate-100">
                <div class="bg-gradient-to-r from-amber-700 via-amber-800 to-slate-900 px-6 py-5 text-white">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-lg font-bold">Pengeluaran Kas Cabang</h2>
                            <p class="text-xs text-amber-100">Dana dicatat dari {{ $branchCashAccount->name ?? 'Kas' }} ({{ $branchCashAccount->code ?? '1110' }})</p>
                        </div>
                        <button type="button" @click="expenseModalOpen = false" class="rounded-xl p-2 text-amber-200 hover:bg-white/10">✕</button>
                    </div>
                </div>
                <form method="POST" action="{{ route('pos.expenses.store') }}" class="p-6 space-y-4">
                    @csrf
                    <input type="hidden" name="expense_date" value="{{ now()->toDateString() }}">
                    <p class="text-xs text-slate-500">Cabang: <strong class="text-slate-800">{{ $operatingBranch->name }}</strong></p>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Kategori biaya</label>
                        <select name="expense_category_id" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                            <option value="">Pilih kategori</option>
                            @forelse ($expenseCategories as $category)
                                <option value="{{ $category->id }}" @selected((int) old('expense_category_id') === (int) $category->id)>{{ $category->name }}</option>
                            @empty
                                <option value="" disabled>Belum ada kategori — hubungi admin cabang</option>
                            @endforelse
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Nominal (Rp)</label>
                        <input type="number" name="amount" min="0.01" step="0.01" required value="{{ old('amount') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono" placeholder="0">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Catatan</label>
                        <textarea name="notes" required rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" placeholder="Contoh: beli token listrik">{{ old('notes') }}</textarea>
                    </div>
                    @if ($errors->any())
                        <div class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">
                            @foreach ($errors->all() as $error)
                                <p>{{ $error }}</p>
                            @endforeach
                        </div>
                    @endif
                    <div class="flex gap-2 pt-2">
                        <button type="button" @click="expenseModalOpen = false" class="flex-1 rounded-xl border border-slate-300 py-2.5 text-sm font-semibold text-slate-700">Batal</button>
                        <button type="submit" class="flex-1 rounded-xl bg-amber-600 py-2.5 text-sm font-bold text-white hover:bg-amber-700" @disabled($expenseCategories->isEmpty())>Simpan</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL 4: TUTUP SHIFT KASIR & REKONSILIASI LACI -->
        <!-- ======================================================== -->
        @if ($hasActiveShift)
        <div 
            x-show="closeShiftModalOpen" 
            x-cloak 
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
        >
            <div class="relative w-full max-w-lg overflow-hidden rounded-3xl bg-white shadow-2xl border border-slate-100">
                <!-- Header Modal Tutup Shift -->
                <div class="bg-gradient-to-r from-rose-900 via-rose-950 to-slate-900 px-8 py-6 text-white">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-rose-500/20 border border-rose-400/30 text-rose-300">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                </svg>
                            </div>
                            <div>
                                <h2 class="text-lg font-bold">Tutup Shift & Rekonsiliasi</h2>
                                <p class="text-xs text-rose-200">Shift #{{ $activeShift->id }} &bull; {{ $activeShift->cashRegister?->name }}</p>
                            </div>
                        </div>
                        <button 
                            type="button" 
                            @click="closeShiftModalOpen = false" 
                            class="rounded-xl p-2 text-rose-300 hover:bg-white/10 hover:text-white transition"
                        >
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>

                <!-- Form Tutup Shift -->
                <form method="POST" action="{{ route('pos.shift.close') }}" class="p-6 space-y-4">
                    @csrf
                    
                    <!-- Ringkasan Sesi Shift -->
                    <div class="rounded-2xl border border-slate-100 bg-slate-50 p-4 space-y-2.5 text-xs">
                        <div class="flex justify-between text-slate-600">
                            <span>Waktu Buka Shift:</span>
                            <span class="font-semibold text-slate-800">{{ $activeShift->opened_at?->format('d/m/Y H:i') }}</span>
                        </div>
                        <div class="flex justify-between text-slate-600">
                            <span>Modal Awal Kasir:</span>
                            <span class="font-bold text-slate-800">Rp {{ number_format($activeShift->opening_balance, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between items-center border-t border-slate-200 pt-2 font-bold text-slate-900">
                            <span>Ekspektasi Saldo Sistem (Modal + Penjualan Tunai − Pengeluaran):</span>
                            <span class="font-mono text-sm text-indigo-700" x-text="formatRupiah(expectedBalance)"></span>
                        </div>
                    </div>

                    <!-- Input Uang Fisik Aktual -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                            Total Uang Fisik di Laci saat ini (Rp) <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 font-bold text-slate-400 text-sm">
                                Rp
                            </span>
                            <input 
                                type="text"
                                inputmode="numeric"
                                x-model="closingBalanceDisplay"
                                @input="updateClosingBalance($event)"
                                placeholder="0"
                                required
                                id="input-uang-fisik-tutup"
                                class="w-full rounded-xl border border-slate-300 bg-white pl-12 pr-4 py-3 text-lg font-black font-mono text-slate-900 focus:border-rose-500 focus:outline-hidden focus:ring-2 focus:ring-rose-500/20"
                            />
                            <input type="hidden" name="actual_closing_balance" :value="closingBalanceRaw" />
                        </div>
                    </div>

                    <!-- Status Rekonsiliasi (Selisih Live) -->
                    <div 
                        class="rounded-xl p-3.5 border transition"
                        :class="{
                            'bg-emerald-50 border-emerald-200 text-emerald-800': shiftDifference === 0,
                            'bg-sky-50 border-sky-200 text-sky-800': shiftDifference > 0,
                            'bg-rose-50 border-rose-200 text-rose-800': shiftDifference < 0
                        }"
                    >
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-bold uppercase tracking-wider">
                                <span x-show="shiftDifference === 0">Status: Seimbang (Pas)</span>
                                <span x-show="shiftDifference > 0">Status: Surplus / Lebih Kas</span>
                                <span x-show="shiftDifference < 0">Status: Selisih Kurang (Defisit)</span>
                            </span>
                            <span 
                                class="text-sm font-black font-mono"
                                x-text="(shiftDifference > 0 ? '+' : '') + formatRupiah(shiftDifference)"
                            ></span>
                        </div>
                        <p class="text-[11px] mt-1 opacity-80">
                            <span x-show="shiftDifference === 0">Uang fisik di laci sesuai dengan perhitungan mutasi kas sistem.</span>
                            <span x-show="shiftDifference > 0">Uang fisik di laci melebihi kalkulasi penjualan tunai dan modal awal.</span>
                            <span x-show="shiftDifference < 0">Uang fisik di laci lebih sedikit dari kalkulasi penjualan tunai dan modal awal.</span>
                        </p>
                    </div>

                    <!-- Catatan Shift (Opsional) -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Catatan Rekonsiliasi (Opsional)
                        </label>
                        <textarea 
                            name="notes" 
                            rows="2"
                            placeholder="Tuliskan keterangan jika terdapat selisih uang kas..."
                            class="w-full rounded-xl border border-slate-300 p-3 text-xs text-slate-800 focus:border-rose-500 focus:outline-hidden focus:ring-2 focus:ring-rose-500/20"
                        ></textarea>
                    </div>

                    <!-- Footer / Buttons -->
                    <div class="border-t border-slate-100 pt-4 flex items-center justify-end gap-3">
                        <button 
                            type="button" 
                            @click="closeShiftModalOpen = false" 
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-100"
                        >
                            Batal
                        </button>
                        <button 
                            type="submit" 
                            id="btn-submit-tutup-shift"
                            class="rounded-xl bg-rose-600 px-6 py-2.5 text-xs font-bold text-white shadow-md hover:bg-rose-700 transition"
                        >
                            Konfirmasi & Tutup Shift →
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <!-- ======================================================== -->
        <!-- MODAL: TAMBAH PELANGGAN BARU LANGSUNG DARI POS KASIR      -->
        <!-- ======================================================== -->
        <div 
            x-show="customerModalOpen" 
            x-cloak 
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm"
        >
            <div 
                class="relative w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl"
                @click.away="if (!isSubmittingCustomer) customerModalOpen = false"
            >
                <div class="bg-indigo-600 px-6 py-4 text-white flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-indigo-200">Manajemen Pelanggan</p>
                        <h2 class="text-lg font-bold">Tambah Pelanggan Baru</h2>
                    </div>
                    <button 
                        type="button" 
                        @click="customerModalOpen = false" 
                        class="text-white hover:text-indigo-200 text-xl font-bold"
                    >&times;</button>
                </div>

                <form @submit.prevent="saveNewCustomer()" class="p-6 space-y-4">
                    <template x-if="customerError">
                        <div class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs font-semibold text-rose-800 flex items-center gap-2">
                            <svg class="h-4 w-4 text-rose-600 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path></svg>
                            <span x-text="customerError"></span>
                        </div>
                    </template>

                    <!-- Nama Pelanggan -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Nama Pelanggan <span class="text-rose-500">*</span>
                        </label>
                        <input 
                            type="text" 
                            x-model="newCustomer.name" 
                            required 
                            placeholder="Contoh: Pak Budi, Toko Tani Subur" 
                            class="w-full rounded-xl border border-slate-300 p-2.5 text-xs text-slate-800 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                            autofocus
                        >
                    </div>

                    <!-- Kategori / Kelompok Harga Pelanggan -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Kategori Pelanggan (Kelompok Harga) <span class="text-rose-500">*</span>
                        </label>
                        <div class="grid grid-cols-2 gap-2 mt-1">
                            <template x-for="g in customerGroups" :key="g.id">
                                <label 
                                    class="flex items-start gap-2 rounded-xl border p-2.5 cursor-pointer text-xs transition"
                                    :class="newCustomer.customer_group_id == g.id ? 'border-indigo-600 bg-indigo-50/70 font-bold text-indigo-900 ring-1 ring-indigo-500' : 'border-slate-200 hover:border-slate-300 text-slate-700'"
                                >
                                    <input 
                                        type="radio" 
                                        name="customer_group_id_radio" 
                                        :value="g.id" 
                                        x-model="newCustomer.customer_group_id" 
                                        class="mt-0.5 text-indigo-600 focus:ring-indigo-500"
                                    >
                                    <div>
                                        <span x-text="g.name"></span>
                                        <span class="block text-[10px] text-slate-400 font-normal" x-text="g.name.toLowerCase().includes('grosir') ? 'Harga Grosir (7%)' : 'Harga Standar/Ecer'"></span>
                                    </div>
                                </label>
                            </template>
                        </div>
                    </div>

                    <!-- Nomor WhatsApp / Telepon -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            No. Telepon / WhatsApp (Opsional)
                        </label>
                        <input 
                            type="tel" 
                            x-model="newCustomer.phone" 
                            placeholder="Contoh: 081234567890" 
                            class="w-full rounded-xl border border-slate-300 p-2.5 text-xs text-slate-800 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                        >
                    </div>

                    <!-- Alamat -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Alamat / Wilayah (Opsional)
                        </label>
                        <textarea 
                            x-model="newCustomer.address" 
                            rows="2" 
                            placeholder="Contoh: Dusun Krajan RT 02/01" 
                            class="w-full rounded-xl border border-slate-300 p-2.5 text-xs text-slate-800 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                        ></textarea>
                    </div>

                    <div class="border-t border-slate-100 pt-3 flex items-center justify-end gap-2.5">
                        <button 
                            type="button" 
                            @click="customerModalOpen = false" 
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-100"
                        >
                            Batal
                        </button>
                        <button 
                            type="submit" 
                            :disabled="isSubmittingCustomer"
                            class="rounded-xl bg-indigo-600 px-5 py-2 text-xs font-bold text-white shadow-md hover:bg-indigo-700 transition disabled:bg-slate-300"
                        >
                            <span x-show="!isSubmittingCustomer">Simpan &amp; Pilih Pelanggan →</span>
                            <span x-show="isSubmittingCustomer" style="display: none;">Menyimpan...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        <!-- ======================================================== -->
        <!-- MODAL: DAFTAR TRANSAKSI TERTUNDA                          -->
        <!-- ======================================================== -->
        <div
            x-show="heldListOpen"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm"
        >
            <div
                class="relative w-full max-w-lg overflow-hidden rounded-2xl bg-white shadow-2xl"
                @click.away="heldListOpen = false"
            >
                <div class="bg-amber-500 px-6 py-4 text-white flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-amber-100">Kasir</p>
                        <h2 class="text-lg font-bold">Transaksi Tertunda</h2>
                    </div>
                    <button
                        type="button"
                        @click="heldListOpen = false"
                        class="text-white hover:text-amber-100 text-xl font-bold"
                    >&times;</button>
                </div>

                <div class="max-h-[60vh] overflow-y-auto divide-y divide-slate-100">
                    <template x-for="held in heldSales" :key="held.id">
                        <div class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-bold text-slate-900" x-text="held.label || heldCustomerLabel(held)"></p>
                                <p class="text-xs text-slate-500">
                                    <span x-text="heldCustomerLabel(held)"></span>
                                    · <span x-text="heldItemCount(held) + ' item'"></span>
                                    · <span class="font-semibold text-slate-700" x-text="formatRupiah(held.total)"></span>
                                </p>
                                <p class="text-[11px] text-slate-400">
                                    <span x-text="formatHeldTime(held.held_at)"></span>
                                    <span x-show="held.held_by" x-text="'· ' + held.held_by"></span>
                                </p>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <button
                                    type="button"
                                    @click="deleteHeldSale(held.id)"
                                    class="rounded-xl border border-rose-200 bg-white px-3 py-1.5 text-xs font-bold text-rose-600 hover:bg-rose-50"
                                >
                                    Hapus
                                </button>
                                <button
                                    type="button"
                                    @click="resumeHeldSale(held.id)"
                                    class="rounded-xl bg-indigo-600 px-4 py-1.5 text-xs font-bold text-white shadow-md hover:bg-indigo-700"
                                >
                                    Lanjutkan
                                </button>
                            </div>
                        </div>
                    </template>
                    <p x-show="heldSales.length === 0" class="px-6 py-8 text-center text-sm text-slate-500">
                        Tidak ada transaksi tertunda.
                    </p>
                </div>
            </div>
        </div>
    </div>

    @include('inventory.partials.smart-search-script')
    @include('partials.decimal-math')
    <!-- Script Alpine.js Penjualan Kasir -->
    <script>
        function posApp(initialProducts, initialCategories, shiftConfig = {}, initialCustomers = [], initialCustomerGroups = []) {
            return {
                products: (initialProducts || []).map(p => ({
                    ...p,
                    price: Number(p.price ?? p.selling_price ?? 0),
                    base_price: Number(p.base_price ?? p.original_selling_price ?? p.selling_price ?? 0),
                    original_selling_price: Number(p.original_selling_price ?? p.base_price ?? p.selling_price ?? 0),
                })),
                categories: initialCategories || [],
                customers: initialCustomers || [],
                customerGroups: initialCustomerGroups || [],
                branchId: shiftConfig.branchId || null,
                customerId: '',
                customerQuery: '',
                customerOpen: false,
                customerShowAll: false,
                customerActive: 0,
                customerGroupId: '',
                customerName: '',
                customerGroupName: '',
                customerModalOpen: false,
                isSubmittingCustomer: false,
                customerError: '',
                newCustomer: {
                    name: '',
                    customer_group_id: '',
                    phone: '',
                    address: '',
                },
                isRecalculatingCart: false,
                selectedCategory: null,
                searchQuery: '',
                scanNotification: '',
                cart: [],
                discountAmount: 0,
                loading: false,
                isOnline: typeof navigator !== 'undefined' ? navigator.onLine : true,
                showReceiptModal: false,
                cashierName: shiftConfig.cashierName || '',
                heldSales: [],
                heldListOpen: false,

                // Inisialisasi awal Alpine.js
                init() {
                    this.receiptPrintFormat = this.loadReceiptPrintFormat();
                    this.heldSales = this.loadHeldSales();
                    window.addEventListener('storage', (event) => {
                        if (event.key === this.heldSalesStorageKey()) {
                            this.heldSales = this.loadHeldSales();
                        }
                    });

                    // 1. Jalankan sinkronisasi awal jika online saat aplikasi dimuat
                    if (navigator.onLine) {
                        this.syncOfflineSales();
                    }

                    // 2. Jalankan sinkronisasi otomatis saat browser kembali online
                    window.addEventListener('online', () => {
                        this.isOnline = true;
                        console.log('[PWA] Jaringan online terdeteksi. Memulai sinkronisasi transaksi offline...');
                        this.syncOfflineSales();
                    });

                    window.addEventListener('offline', () => {
                        this.isOnline = false;
                        console.log('[PWA] Jaringan offline terdeteksi. Transaksi berikutnya akan disimpan di IndexedDB lokal.');
                    });
                },

                // Helper token API Sanctum
                getApiToken() {
                    const meta = document.querySelector('meta[name="pos-token"]');
                    return meta ? meta.content : '';
                },

                // State Shift Kasir & Rekonsiliasi
                hasActiveShift: shiftConfig.hasActiveShift ?? false,
                expectedBalance: Number(shiftConfig.expectedBalance || 0),
                closeShiftModalOpen: false,
                expenseModalOpen: @json($errors->any() && old('expense_category_id')),
                openingBalanceDisplay: '',
                openingBalanceRaw: 0,
                closingBalanceDisplay: '',
                closingBalanceRaw: 0,

                get shiftDifference() {
                    return (this.closingBalanceRaw || 0) - this.expectedBalance;
                },

                setOpeningBalance(amount) {
                    this.openingBalanceRaw = Number(amount);
                    this.openingBalanceDisplay = (amount).toLocaleString('id-ID');
                },

                updateOpeningBalance(event) {
                    const clean = event.target.value.replace(/[^0-9]/g, '');
                    const val = clean ? parseInt(clean, 10) : 0;
                    this.openingBalanceRaw = val;
                    this.openingBalanceDisplay = val > 0 ? val.toLocaleString('id-ID') : '';
                },

                async openCloseShiftModal() {
                    try {
                        const response = await fetch('{{ route('pos.shift.expected') }}', {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        });
                        if (response.ok) {
                            const data = await response.json();
                            if (data.expected_balance !== null && data.expected_balance !== undefined) {
                                this.expectedBalance = Number(data.expected_balance) || 0;
                            }
                        }
                    } catch (error) {
                        console.warn('Gagal memuat ulang saldo laci, memakai nilai terakhir.', error);
                    }

                    this.closingBalanceRaw = this.expectedBalance;
                    this.closingBalanceDisplay = this.expectedBalance > 0 ? this.expectedBalance.toLocaleString('id-ID') : '0';
                    this.closeShiftModalOpen = true;
                },

                updateClosingBalance(event) {
                    const clean = event.target.value.replace(/[^0-9]/g, '');
                    const val = clean ? parseInt(clean, 10) : 0;
                    this.closingBalanceRaw = val;
                    this.closingBalanceDisplay = val > 0 ? val.toLocaleString('id-ID') : '';
                },

                // State Modal Pembayaran
                paymentModalOpen: false,
                paymentMethod: 'cash',
                dueDate: '',
                cashTendered: 0,
                cashPaidAmount: 0,
                transferPaidAmount: 0,
                checkoutError: '',
                checkoutKey: '',

                // Helper selectedCustomer untuk validasi transaksi tempo
                get selectedCustomer() {
                    return Boolean(this.customerId);
                },

                // State Sukses Transaksi
                receiptOpen: false,
                lastReceiptNumber: '',
                lastSale: null,
                lastSaleTotal: 0,
                lastCashTendered: 0,
                lastChangeDue: 0,
                lastPaymentMethod: 'cash',
                lastDownPayment: 0,
                lastSplitCashPaid: 0,
                lastSplitTransferPaid: 0,

                receiptPrintFormat: 'thermal_24x14',
                receiptPrintFormatStorageKey: 'majubersama_pos_receipt_print_format',
                receiptPrintFormats: [
                    { id: 'thermal_24x14', group: 'thermal', label: 'Thermal 24 × 14 cm', hint: 'Landscape · kertas printer kasir toko' },
                    { id: 'a4', group: 'home', label: 'Kertas A4', hint: 'Portrait · printer inkjet/laser rumahan' },
                    { id: 'letter', group: 'home', label: 'Kertas Letter', hint: '8.5″ × 11″ (US)' },
                    { id: 'legal', group: 'home', label: 'Kertas Legal', hint: '8.5″ × 14″ (US) · banyak baris' },
                ],

                get tempoDownPayment() {
                    return Math.min(Math.max(0, Number(this.cashTendered) || 0), this.grandTotal);
                },

                get splitPaymentTotal() {
                    return this.roundSen(Math.max(0, Number(this.cashPaidAmount) || 0) + Math.max(0, Number(this.transferPaidAmount) || 0));
                },

                get splitPaymentDiff() {
                    return this.roundSen(this.grandTotal - this.splitPaymentTotal);
                },

                isCreditPaymentMethod() {
                    return ['tempo', 'partial_tempo'].includes(this.paymentMethod);
                },

                splitPaymentBalanced() {
                    return Math.abs(this.splitPaymentDiff) < 0.005;
                },

                selectPartialTempoPayment() {
                    this.paymentMethod = 'partial_tempo';
                    this.cashTendered = 0;
                },

                selectSplitCashTransferPayment() {
                    this.paymentMethod = 'split_cash_transfer';
                    const half = this.roundSen(this.grandTotal / 2);
                    this.cashPaidAmount = half;
                    this.transferPaidAmount = this.roundSen(this.grandTotal - half);
                },

                paymentSummaryAmount() {
                    if (this.isCreditPaymentMethod()) {
                        return Math.max(0, this.grandTotal - this.tempoDownPayment);
                    }
                    if (this.paymentMethod === 'split_cash_transfer') {
                        return Math.abs(this.splitPaymentDiff);
                    }
                    return Math.abs(this.changeDue);
                },

                paymentSummaryPositive() {
                    if (this.paymentMethod === 'split_cash_transfer') {
                        return this.splitPaymentBalanced();
                    }
                    if (this.isCreditPaymentMethod()) {
                        return true;
                    }
                    return this.changeDue >= 0;
                },

                canSubmitCheckout() {
                    if (this.paymentMethod === 'cash' && this.changeDue < 0) {
                        return false;
                    }
                    if (this.paymentMethod === 'partial_tempo') {
                        const paid = this.tempoDownPayment;
                        if (!this.selectedCustomer || !this.dueDate) return false;
                        if (paid <= 0 || paid >= this.grandTotal) return false;
                        return true;
                    }
                    if (this.paymentMethod === 'split_cash_transfer') {
                        return this.splitPaymentBalanced() && this.splitPaymentTotal > 0;
                    }
                    return true;
                },

                newCheckoutKey() {
                    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                        return window.crypto.randomUUID();
                    }
                    return Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
                },

                // Filter Katalog Produk berdasarkan Kategori dan Search Query
                get filteredProducts() {
                    let list = this.products;

                    if (this.selectedCategory !== null) {
                        list = list.filter(p => p.category_id === this.selectedCategory);
                    }

                    if (this.searchQuery.trim()) {
                        list = ProductSmartSearch.search(list, this.searchQuery, list.length);
                    }

                    return list;
                },

                highlight(text) {
                    return ProductSmartSearch.highlight(text, this.searchQuery);
                },

                get totalItems() {
                    return this.cart.reduce((sum, item) => sum + item.quantity, 0);
                },

                get subtotal() {
                    return this.cart.reduce((sum, item) => sum + (Number(item.price || item.product?.selling_price || 0) * item.quantity), 0);
                },

                get itemDiscountTotal() {
                    return this.roundSen(this.cart.reduce((sum, item) => sum + this.lineDiscount(item), 0));
                },

                get netSubtotal() {
                    return Math.max(0, this.roundSen(this.subtotal - this.itemDiscountTotal));
                },

                get grandTotal() {
                    const disc = Math.max(0, Number(this.discountAmount || 0));
                    return Math.max(0, this.roundSen(this.netSubtotal - disc));
                },

                roundSen(value) {
                    return Math.round(Number(value || 0) * 100) / 100;
                },

                lineGross(item) {
                    return Number(item.price || 0) * item.quantity;
                },

                // Nominal diskon baris, dibulatkan ke sen agar sama dengan yang divalidasi server
                lineDiscount(item) {
                    const gross = this.lineGross(item);
                    const value = Math.max(0, Number(item.discountValue || 0));
                    const raw = item.discountMode === 'pct' ? gross * Math.min(value, 100) / 100 : value;
                    return Math.round(Math.min(raw, gross) * 100) / 100;
                },

                lineNet(item) {
                    return Math.max(0, this.lineGross(item) - this.lineDiscount(item));
                },

                toggleItemDiscount(item) {
                    item.showDiscount = !item.showDiscount;
                },

                setItemDiscountMode(item, mode) {
                    if (item.discountMode === mode) return;
                    item.discountMode = mode;
                    item.discountValue = 0;
                    this.validateDiscount();
                },

                clampItemDiscount(item) {
                    const limit = item.discountMode === 'pct' ? 100 : this.lineGross(item);
                    if (item.discountValue < 0) item.discountValue = 0;
                    if (item.discountValue > limit) item.discountValue = limit;
                    this.validateDiscount();
                },

                get changeDue() {
                    return (this.cashTendered || 0) - this.grandTotal;
                },

                validateDiscount() {
                    if (this.discountAmount < 0) this.discountAmount = 0;
                    if (this.discountAmount > this.netSubtotal) {
                        this.discountAmount = this.netSubtotal;
                    }
                },

                // Menghitung jumlah barang untuk kelompok barang tertentu
                getCategoryCount(cat) {
                    if (!cat) return 0;
                    if (this.products && Array.isArray(this.products)) {
                        return this.products.filter(p => p.category_id === cat.id).length;
                    }
                    return cat.products_count ?? 0;
                },

                // Format teks ketersediaan stok di cabang lain
                formatOtherBranchStock(list) {
                    if (!list || !Array.isArray(list) || list.length === 0) return '';
                    return list.map(item => `${item.branch_name} (${item.stock})`).join(', ');
                },

                // Fetch data katalog produk dari API dengan parameter pencarian dan customer_id / customer_group_id
                async fetchProducts() {
                    try {
                        const params = new URLSearchParams();
                        if (this.searchQuery && this.searchQuery.trim()) {
                            params.append('search', this.searchQuery.trim());
                        }
                        if (this.customerId) {
                            params.append('customer_id', this.customerId);
                        }
                        if (this.customerGroupId) {
                            params.append('customer_group_id', this.customerGroupId);
                        }

                        const url = '/api/products' + (params.toString() ? '?' + params.toString() : '');
                        const response = await fetch(url, {
                            headers: {
                                'Accept': 'application/json',
                                'Authorization': 'Bearer ' + this.getApiToken(),
                            },
                        });

                        if (response.ok) {
                            const payload = await response.json();
                            const list = payload.data || [];
                            const previousPrices = new Map(this.products.map(p => [String(p.id), p.prices_by_group]));
                            this.products = list.map(p => ({
                                ...p,
                                price: Number(p.price ?? p.selling_price ?? 0),
                                base_price: Number(p.base_price ?? p.original_selling_price ?? p.selling_price ?? 0),
                                original_selling_price: Number(p.original_selling_price ?? p.base_price ?? p.selling_price ?? 0),
                                prices_by_group: p.prices_by_group || previousPrices.get(String(p.id)) || null,
                            }));
                        }
                    } catch (err) {
                        console.error('Gagal mengambil daftar produk:', err);
                    }
                },

                // Modal Tambah Pelanggan Baru dari POS
                openCustomerModal() {
                    this.customerError = '';
                    const defaultGroup = (this.customerGroups || []).find(g => (g.name || '').toLowerCase().includes('umum') || (g.name || '').toLowerCase().includes('retail')) || (this.customerGroups || [])[0];
                    this.newCustomer = {
                        name: '',
                        customer_group_id: defaultGroup ? defaultGroup.id : '',
                        phone: '',
                        address: '',
                    };
                    this.customerModalOpen = true;
                },

                async saveNewCustomer() {
                    const name = (this.newCustomer.name || '').trim();
                    if (!name) {
                        this.customerError = 'Nama pelanggan wajib diisi.';
                        return;
                    }
                    if (!this.newCustomer.customer_group_id) {
                        this.customerError = 'Kategori kelompok harga pelanggan wajib dipilih.';
                        return;
                    }

                    this.isSubmittingCustomer = true;
                    this.customerError = '';

                    try {
                        const csrfToken = document.querySelector('input[name="_token"]')?.value || '{{ csrf_token() }}';
                        const res = await fetch('{{ route('pos.customers.store') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                                'Authorization': 'Bearer ' + this.getApiToken(),
                            },
                            body: JSON.stringify({ ...this.newCustomer, branch_id: this.branchId }),
                        });

                        const data = await res.json();

                        if (!res.ok) {
                            this.customerError = data.message || 'Gagal mendaftarkan pelanggan.';
                            return;
                        }

                        const created = data.customer;
                        this.customers.push(created);
                        this.chooseCustomer(created);

                        this.customerModalOpen = false;
                        const groupName = created.customer_group?.name || 'Umum';
                        this.scanNotification = `✓ Pelanggan "${created.name}" berhasil didaftarkan [${groupName}]`;
                        setTimeout(() => { this.scanNotification = ''; }, 4500);

                    } catch (err) {
                        console.error('Error menyimpan pelanggan:', err);
                        this.customerError = 'Terjadi kesalahan sistem saat menghubungi server.';
                    } finally {
                        this.isSubmittingCustomer = false;
                    }
                },

                priceTierLabel(group) {
                    const name = (group?.name || '').trim();
                    const lower = name.toLowerCase();
                    if (lower.includes('grosir')) return 'Harga Grosir';
                    if (lower.includes('ecer') || lower.includes('umum') || lower.includes('retail') || lower.includes('standar')) {
                        return name ? 'Harga Ecer · ' + name : 'Harga Ecer';
                    }
                    return name ? 'Harga ' + name : 'Harga Ecer';
                },

                activePriceLabel() {
                    if (!this.customerGroupId) return 'Harga Ecer';
                    const selected = (this.customerGroups || []).find(g => String(g.id) === String(this.customerGroupId));
                    return selected ? this.priceTierLabel(selected) : (this.customerGroupName ? 'Harga ' + this.customerGroupName : 'Harga Ecer');
                },

                productAtPriceTier(product, groupKey) {
                    const map = product?.prices_by_group;
                    if (!map || map[groupKey] === undefined || map[groupKey] === null) return product;
                    const price = Number(map[groupKey]);
                    const base = Number(map[''] ?? product.base_price ?? product.original_selling_price ?? price);
                    return {
                        ...product,
                        selling_price: price,
                        price,
                        original_selling_price: base,
                        base_price: base,
                    };
                },

                catalogHasLocalPrices() {
                    return this.products.some(product => product.prices_by_group);
                },

                async refreshCatalogPrices() {
                    this.applyPriceFilter();
                    if (!this.catalogHasLocalPrices()) {
                        await this.fetchProducts();
                    }
                },

                applyPriceFilter() {
                    const key = this.customerGroupId ? String(this.customerGroupId) : '';
                    this.products = this.products.map(product => this.productAtPriceTier(product, key));
                    this.cart = this.cart.map(item => {
                        const productId = item.id || item.product?.id;
                        const source = this.products.find(product => String(product.id) === String(productId));
                        if (!source) return item;
                        const price = Number(source.selling_price ?? source.price ?? 0);
                        const base = Number(source.base_price ?? source.original_selling_price ?? price);
                        return {
                            ...item,
                            price,
                            base_price: base,
                            product: {
                                ...item.product,
                                selling_price: price,
                                price,
                                original_selling_price: base,
                                base_price: base,
                            },
                            subtotal: price * item.quantity,
                        };
                    });
                },

                // Event ketika dropdown tipe pelanggan (customer group) berubah
                async onCustomerGroupChange() {
                    if (this.customerGroupId) {
                        const selected = (this.customerGroups || []).find(g => String(g.id) === String(this.customerGroupId));
                        this.customerGroupName = selected ? selected.name : '';
                    } else {
                        this.customerGroupName = '';
                    }

                    await this.refreshCatalogPrices();

                    if (this.cart.length > 0) {
                        await this.recalculateCartPrices();
                    }
                },

                customerResults() {
                    const query = (this.customerQuery || '').trim();
                    if (!query || this.customerShowAll) {
                        return [...(this.customers || [])].sort((a, b) => (a.name || '').localeCompare(b.name || '', 'id'));
                    }
                    const indexed = (this.customers || []).map(customer => ({
                        ...customer,
                        sku: customer.phone || '',
                        category: [customer.branch?.name, customer.customer_group?.name].filter(Boolean).join(' '),
                    }));
                    return ProductSmartSearch.search(indexed, query, 12);
                },
                openCustomerList() {
                    if (this.customerOpen) return;
                    this.customerOpen = true;
                    this.customerShowAll = true;
                    const selectedIndex = this.customerResults().findIndex(c => String(c.id) === String(this.customerId));
                    this.customerActive = Math.max(0, selectedIndex);
                    this.scrollActiveCustomerIntoView();
                },
                onCustomerQuery() {
                    this.customerOpen = true;
                    this.customerShowAll = false;
                    this.customerActive = 0;
                    if ((this.customerQuery || '').trim() === '' && this.customerId) {
                        this.customerId = '';
                        this.onCustomerChange();
                    }
                },
                moveCustomer(step) {
                    if (!this.customerOpen) {
                        this.openCustomerList();
                        return;
                    }
                    const total = this.customerResults().length;
                    if (!total) return;
                    this.customerActive = (this.customerActive + step + total) % total;
                    this.scrollActiveCustomerIntoView();
                },
                scrollActiveCustomerIntoView() {
                    this.$nextTick(() => {
                        this.$root.querySelectorAll('[data-customer-option]')[this.customerActive]?.scrollIntoView({ block: 'nearest' });
                    });
                },
                confirmCustomer() {
                    const match = this.customerResults()[this.customerActive];
                    if (match) this.chooseCustomer(match);
                },
                chooseCustomer(customer) {
                    this.customerId = String(customer.id);
                    this.customerQuery = this.customerLabel(customer);
                    this.customerOpen = false;
                    this.customerShowAll = false;
                    this.onCustomerChange();
                },
                clearCustomer() {
                    this.customerId = '';
                    this.customerQuery = '';
                    this.customerOpen = false;
                    this.customerShowAll = false;
                    this.onCustomerChange();
                },
                customerLabel(customer) {
                    return [customer?.name, customer?.phone, customer?.branch?.name].filter(Boolean).join(' · ');
                },
                // Event ketika pelanggan atau kelompok harga berubah
                async onCustomerChange() {
                    // Update label pelanggan & tier kelompok
                    if (this.customerId) {
                        const selected = (this.customers || []).find(c => String(c.id) === String(this.customerId));
                        this.customerName = selected ? selected.name : '';
                        if (selected && selected.customer_group_id) {
                            this.customerGroupId = String(selected.customer_group_id);
                            this.customerGroupName = selected?.customer_group?.name || '';
                        }
                    } else {
                        // Tipe harga ikut dilepas agar pembeli berikutnya tidak mewarisi harga grosir
                        this.customerName = '';
                        this.customerGroupId = '';
                        this.customerGroupName = '';
                    }

                    await this.refreshCatalogPrices();

                    if (this.cart.length > 0) {
                        await this.recalculateCartPrices();
                    }
                },

                // Looping pada isi keranjang saat ini, fetch ulang harga tiap item
                async recalculateCartPrices() {
                    this.isRecalculatingCart = true;
                    try {
                        await Promise.all(this.cart.map(async (item) => {
                            const productId = item.id || item.product?.id;
                            if (!productId) return;

                            const url = `/api/products/${productId}?customer_id=${this.customerId || ''}&customer_group_id=${this.customerGroupId || ''}`;
                            const res = await fetch(url, {
                                headers: {
                                    'Accept': 'application/json',
                                    'Authorization': 'Bearer ' + this.getApiToken(),
                                },
                            });

                            if (res.ok) {
                                const payload = await res.json();
                                const updated = payload.data;
                                if (updated) {
                                    const newPrice = Number(updated.selling_price ?? updated.price ?? 0);
                                    const basePrice = Number(updated.original_selling_price ?? updated.base_price ?? updated.selling_price ?? newPrice);

                                    item.product = updated;
                                    item.price = newPrice;
                                    item.base_price = basePrice;
                                    item.subtotal = newPrice * item.quantity;
                                }
                            }
                        }));
                    } catch (err) {
                        console.error('Gagal memperbarui harga keranjang:', err);
                    } finally {
                        this.isRecalculatingCart = false;
                    }
                },

                // Scan Barcode / Quick Add via Enter (menyertakan customer_id)
                async handleScanOrSearch() {
                    if (!this.hasActiveShift) {
                        alert('Shift kasir belum dibuka! Silakan buka shift terlebih dahulu dengan memasukkan modal awal.');
                        return;
                    }

                    if (!this.searchQuery.trim()) return;

                    const q = this.searchQuery.trim();

                    // Coba lookup barcode via API dengan parameter customer_id
                    try {
                        const barcodeUrl = `/api/products/barcode/${encodeURIComponent(q)}?customer_id=${this.customerId || ''}&customer_group_id=${this.customerGroupId || ''}`;
                        const response = await fetch(barcodeUrl, {
                            headers: {
                                'Accept': 'application/json',
                                'Authorization': 'Bearer ' + this.getApiToken(),
                            },
                        });

                        if (response.ok) {
                            const payload = await response.json();
                            if (payload.data) {
                                this.addToCart(payload.data);
                                this.notifyScan('✓ ' + payload.data.name + ' ditambahkan ke transaksi');
                                this.searchQuery = '';
                                return;
                            }
                        }
                    } catch (err) {
                        // Fallback ke pencarian lokal jika terjadi kegagalan jaringan
                    }

                    // Cek exact match SKU di list produk lokal
                    const exactSku = ProductSmartSearch.exactSku(this.products, q);
                    if (exactSku) {
                        this.addToCart(exactSku);
                        this.notifyScan('✓ ' + exactSku.name + ' ditambahkan ke transaksi');
                        this.searchQuery = '';
                        return;
                    }

                    // Cek jika hanya ada 1 produk yang matching di filter lokal
                    const matches = this.filteredProducts;
                    if (matches.length === 1) {
                        this.addToCart(matches[0]);
                        this.notifyScan('✓ ' + matches[0].name + ' ditambahkan ke transaksi');
                        this.searchQuery = '';
                        return;
                    }
                },

                notifyScan(text) {
                    this.scanNotification = text;
                    setTimeout(() => {
                        this.scanNotification = '';
                    }, 2500);
                },

                addToCart(product) {
                    if (!this.hasActiveShift) {
                        alert('Shift kasir belum dibuka! Silakan masukkan modal awal dan buka shift terlebih dahulu.');
                        return;
                    }

                    if (Number(product.stock) < 0.001) return;

                    const existing = this.cart.find(item => (item.id || item.product.id) === product.id);
                    if (existing) {
                        if (existing.quantity < product.stock) {
                            existing.quantity++;
                            existing.subtotal = existing.price * existing.quantity;
                        } else {
                            alert('Jumlah melebihi stok barang yang tersedia (' + product.stock + ').');
                        }
                        return;
                    }

                    const priced = this.productAtPriceTier(product, this.customerGroupId ? String(this.customerGroupId) : '');
                    const price = Number(priced.selling_price ?? priced.price ?? 0);
                    const basePrice = Number(priced.original_selling_price ?? priced.base_price ?? price);

                    this.cart.push({
                        id: product.id,
                        product: priced,
                        price: price,
                        base_price: basePrice,
                        quantity: 1,
                        subtotal: price * 1,
                        showDiscount: false,
                        discountMode: 'rp',
                        discountValue: 0,
                    });
                },

                setQuantity(productId, raw) {
                    const item = this.cart.find(i => (i.id || i.product.id) === productId);
                    if (!item) return;
                    const product = this.products.find(p => p.id === productId) || item.product;
                    const newQty = DecimalMath.qty(raw);
                    if (newQty <= 0) {
                        this.removeFromCart(productId);
                        return;
                    }
                    if (product && newQty > Number(product.stock)) {
                        alert('Jumlah melebihi stok yang tersedia (' + product.stock + ').');
                        return;
                    }
                    item.quantity = newQty;
                    item.subtotal = DecimalMath.mul(newQty, item.price);
                    this.clampItemDiscount(item);
                },

                changeQuantity(productId, amount) {
                    const item = this.cart.find(i => (i.id || i.product.id) === productId);
                    if (!item) return;

                    const product = this.products.find(p => p.id === productId) || item.product;
                    const newQty = item.quantity + amount;

                    if (newQty <= 0) {
                        this.removeFromCart(productId);
                        return;
                    }

                    if (product && newQty > product.stock) {
                        alert('Jumlah melebihi stok yang tersedia (' + product.stock + ').');
                        return;
                    }

                    item.quantity = newQty;
                    item.subtotal = item.price * newQty;
                    this.clampItemDiscount(item);
                },

                removeFromCart(productId) {
                    this.cart = this.cart.filter(i => (i.id || i.product.id) !== productId);
                    this.validateDiscount();
                },

                checkoutItemsPayload() {
                    return this.cart.map(i => ({
                        product_id: i.id || i.product.id,
                        quantity: i.quantity,
                        discount_amount: this.lineDiscount(i),
                    }));
                },

                clearCart() {
                    if (confirm('Apakah Anda yakin ingin mengosongkan rincian transaksi?')) {
                        this.cart = [];
                        this.discountAmount = 0;
                    }
                },

                // Transaksi tertunda disimpan per cabang di browser ini, bisa dilanjutkan kasir mana pun
                heldSalesStorageKey() {
                    return 'pos_held_sales_branch_' + (this.branchId || 'default');
                },

                loadHeldSales() {
                    try {
                        const parsed = JSON.parse(localStorage.getItem(this.heldSalesStorageKey()) || '[]');
                        return Array.isArray(parsed)
                            ? parsed.filter(held => held && Array.isArray(held.cart) && held.cart.length > 0)
                            : [];
                    } catch (err) {
                        console.warn('[POS] Data transaksi tertunda tidak terbaca, diabaikan:', err);
                        return [];
                    }
                },

                persistHeldSales() {
                    try {
                        localStorage.setItem(this.heldSalesStorageKey(), JSON.stringify(this.heldSales));
                        return true;
                    } catch (err) {
                        console.error('[POS] Gagal menyimpan transaksi tertunda:', err);
                        alert('Gagal menyimpan transaksi tertunda di perangkat ini.');
                        return false;
                    }
                },

                holdCurrentSale() {
                    if (this.cart.length === 0) return false;

                    const labelInput = prompt('Catatan transaksi tertunda (opsional), mis. nama pembeli:', this.customerName || '');
                    if (labelInput === null) return false;

                    const snapshot = {
                        id: Date.now() + Math.floor(Math.random() * 1000),
                        label: labelInput.trim(),
                        held_at: new Date().toISOString(),
                        held_by: this.cashierName,
                        cart: JSON.parse(JSON.stringify(this.cart)),
                        discountAmount: Number(this.discountAmount || 0),
                        customerId: this.customerId,
                        customerQuery: this.customerQuery,
                        customerName: this.customerName,
                        customerGroupId: this.customerGroupId,
                        customerGroupName: this.customerGroupName,
                        total: this.grandTotal,
                    };

                    this.heldSales = [snapshot, ...this.heldSales];
                    if (!this.persistHeldSales()) {
                        this.heldSales = this.heldSales.filter(held => held.id !== snapshot.id);
                        return false;
                    }

                    this.resetActiveSale();
                    this.notifyScan('✓ Transaksi ditunda' + (snapshot.label ? ': ' + snapshot.label : ''));
                    return true;
                },

                resetActiveSale() {
                    const hadPriceTier = Boolean(this.customerId || this.customerGroupId);

                    this.cart = [];
                    this.discountAmount = 0;
                    this.dueDate = '';
                    this.customerId = '';
                    this.customerQuery = '';
                    this.customerName = '';
                    this.customerGroupId = '';
                    this.customerGroupName = '';
                    this.customerOpen = false;
                    this.customerShowAll = false;

                    this.refreshCatalogPrices();
                },

                async resumeHeldSale(heldId) {
                    const held = this.heldSales.find(item => item.id === heldId);
                    if (!held) return;

                    if (this.cart.length > 0) {
                        if (!confirm('Transaksi yang sedang berjalan akan ditunda terlebih dahulu. Lanjutkan?')) return;
                        if (!this.holdCurrentSale()) return;
                    }

                    this.heldSales = this.heldSales.filter(item => item.id !== heldId);
                    this.persistHeldSales();

                    const customerStillExists = held.customerId
                        && (this.customers || []).some(c => String(c.id) === String(held.customerId));

                    this.cart = held.cart;
                    this.discountAmount = Number(held.discountAmount || 0);
                    this.customerId = customerStillExists ? String(held.customerId) : '';
                    this.customerQuery = customerStillExists ? (held.customerQuery || '') : '';
                    this.customerName = customerStillExists ? (held.customerName || '') : '';
                    this.customerGroupId = held.customerGroupId ? String(held.customerGroupId) : '';
                    this.customerGroupName = held.customerGroupName || '';
                    this.heldListOpen = false;
                    await this.refreshCatalogPrices();
                    await this.recalculateCartPrices();
                    this.validateDiscount();
                    this.notifyScan('✓ Transaksi tertunda dilanjutkan' + (held.label ? ': ' + held.label : ''));
                },

                deleteHeldSale(heldId) {
                    if (!confirm('Hapus transaksi tertunda ini? Data tidak dapat dikembalikan.')) return;
                    this.heldSales = this.heldSales.filter(item => item.id !== heldId);
                    this.persistHeldSales();
                    if (this.heldSales.length === 0) {
                        this.heldListOpen = false;
                    }
                },

                heldItemCount(held) {
                    return DecimalMath.qty((held.cart || []).reduce((sum, item) => sum + Number(item.quantity || 0), 0));
                },

                heldCustomerLabel(held) {
                    return held.customerName || held.customerGroupName || 'Umum';
                },

                formatHeldTime(iso) {
                    const date = new Date(iso);
                    if (Number.isNaN(date.getTime())) return '-';
                    return date.toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
                },

                // Buka Modal Pembayaran
                openPaymentModal() {
                    if (!this.hasActiveShift) {
                        alert('Shift kasir belum dibuka! Silakan buka shift terlebih dahulu.');
                        return;
                    }

                    if (this.cart.length === 0) return;
                    this.paymentMethod = 'cash';
                    this.cashTendered = this.grandTotal; // default uang pas
                    this.cashPaidAmount = 0;
                    this.transferPaidAmount = 0;
                    this.checkoutError = '';
                    this.checkoutKey = this.newCheckoutKey();
                    this.paymentModalOpen = true;

                    this.$nextTick(() => {
                        if (this.$refs.cashInput) {
                            this.$refs.cashInput.select();
                        }
                    });
                },

                setCash(amount) {
                    this.cashTendered = amount;
                },

                nextRoundUpNominal(total) {
                    if (total <= 0) return 0;
                    if (total <= 20000) return 20000;
                    if (total <= 50000) return 50000;
                    if (total <= 100000) return 100000;
                    return Math.ceil(total / 50000) * 50000;
                },

                // Proses Checkout ke API (menyertakan customer_id & due_date untuk tempo)
                async processCheckout() {
                    if (this.loading || this.receiptOpen || this.showReceiptModal || this.cart.length === 0) return;

                    if (!this.hasActiveShift) {
                        alert('Shift kasir belum dibuka! Silakan buka shift terlebih dahulu.');
                        return;
                    }

                    if (this.paymentMethod === 'tempo' && !this.selectedCustomer) {
                        alert('Gagal: Silakan pilih nama pelanggan terlebih dahulu!');
                        return;
                    }

                    if (this.paymentMethod === 'tempo' && !this.dueDate) {
                        alert('Gagal: Tanggal jatuh tempo wajib diisi!');
                        return;
                    }

                    if (this.paymentMethod === 'partial_tempo') {
                        if (!this.selectedCustomer) {
                            alert('Gagal: Pilih pelanggan untuk sisa tempo!');
                            return;
                        }
                        if (!this.dueDate) {
                            alert('Gagal: Tanggal jatuh tempo wajib diisi!');
                            return;
                        }
                        const paid = this.tempoDownPayment;
                        if (paid <= 0 || paid >= this.grandTotal) {
                            alert('Nominal bayar sekarang harus lebih dari 0 dan lebih kecil dari total belanja.');
                            return;
                        }
                    }

                    if (this.paymentMethod === 'split_cash_transfer' && !this.splitPaymentBalanced()) {
                        alert('Jumlah tunai + transfer harus sama dengan total belanja.');
                        return;
                    }

                    if (this.paymentMethod === 'cash' && this.changeDue < 0) {
                        alert('Uang pembayaran tunai masih kurang!');
                        return;
                    }

                    this.loading = true;
                    this.checkoutError = '';
                    if (!this.checkoutKey) this.checkoutKey = this.newCheckoutKey();

                    const isCredit = this.isCreditPaymentMethod();
                    const isSplit = this.paymentMethod === 'split_cash_transfer';
                    const checkoutPayload = {
                        customer_id: this.customerId ? Number(this.customerId) : null,
                        customer_group_id: this.customerGroupId ? Number(this.customerGroupId) : null,
                        branch_id: this.branchId,
                        payment_method: this.paymentMethod,
                        due_date: isCredit ? (this.dueDate || null) : null,
                        discount_amount: Number(this.discountAmount || 0),
                        paid_amount: isCredit ? this.tempoDownPayment : (isSplit ? this.splitPaymentTotal : null),
                        cash_paid_amount: isSplit ? Number(this.cashPaidAmount || 0) : null,
                        transfer_paid_amount: isSplit ? Number(this.transferPaidAmount || 0) : null,
                        idempotency_key: this.checkoutKey,
                        items: this.checkoutItemsPayload(),
                    };
                    this.lastPaymentMethod = this.paymentMethod;
                    this.lastDownPayment = isCredit ? this.tempoDownPayment : 0;
                    this.lastSplitCashPaid = isSplit ? Number(this.cashPaidAmount || 0) : 0;
                    this.lastSplitTransferPaid = isSplit ? Number(this.transferPaidAmount || 0) : 0;

                    // 1. Percabangan Jika Kondisi Offline
                    if (!navigator.onLine) {
                        const payload = checkoutPayload;

                        // Simpan payload transaksi ke Dexie IndexedDB
                        if (window.posDB && window.posDB.sync_queue) {
                            await window.posDB.sync_queue.add({
                                payload: payload,
                                status: 'pending',
                                created_at: new Date().toISOString()
                            });
                            console.log('[POS Offline] Transaksi disimpan ke Dexie sync_queue:', payload);
                        }

                        // Buat nomor struk sementara
                        const offlineReceiptNumber = 'OFFLINE-' + Date.now();

                        // Kurangi stok produk lokal di UI
                        this.products = this.products.map(p => {
                            const soldItem = this.cart.find(ci => (ci.id || ci.product?.id) === p.id);
                            return soldItem ? { ...p, stock: p.stock - soldItem.quantity } : p;
                        });

                        // Set info struk untuk tampilan modal
                        this.lastReceiptNumber = offlineReceiptNumber;
                        this.lastSale = { items: [...this.cart] };
                        this.lastSaleTotal = this.grandTotal;
                        this.lastCashTendered = this.cashTendered;
                        this.lastChangeDue = Math.max(0, this.changeDue);

                        // Tampilkan modal struk sukses
                        this.paymentModalOpen = false;
                        this.receiptOpen = true;
                        this.showReceiptModal = true;

                        // Kosongkan keranjang belanja
                        this.cart = [];
                        this.discountAmount = 0;
                        this.dueDate = '';
                        this.checkoutKey = '';

                        this.loading = false;
                        return;
                    }

                    // 2. Alur Online Standar via Fetch / AJAX POST
                    try {
                        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content 
                            || document.querySelector('input[name="_token"]')?.value 
                            || '';

                        const response = await fetch('/pos', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                                'Authorization': 'Bearer ' + this.getApiToken(),
                            },
                            body: JSON.stringify(checkoutPayload),
                        });

                        const payload = await response.json();
                        if (!response.ok) {
                            throw new Error(payload.message || 'Gagal memproses transaksi checkout.');
                        }

                        if (payload.expected_balance !== null && payload.expected_balance !== undefined) {
                            this.expectedBalance = Number(payload.expected_balance) || 0;
                        }

                        // Update local stocks
                        this.products = this.products.map(p => {
                            const soldItem = (payload.sale?.items || []).find(si => si.product_id === p.id);
                            return soldItem ? { ...p, stock: p.stock - soldItem.quantity } : p;
                        });

                        // Set info struk
                        this.lastReceiptNumber = payload.receipt_number;
                        this.lastSale = payload.sale;
                        this.lastSaleTotal = this.grandTotal;
                        this.lastCashTendered = this.cashTendered;
                        this.lastChangeDue = Math.max(0, this.changeDue);

                        // Tutup modal bayar & buka modal sukses
                        this.paymentModalOpen = false;
                        this.receiptOpen = true;
                        this.showReceiptModal = true;

                        // Keranjang dikosongkan agar klik susulan tidak bisa mengirim nota kedua.
                        this.cart = [];
                        this.discountAmount = 0;
                        this.dueDate = '';

                        this.$nextTick(() => this.autoPrintReceiptAfterSale());

                    } catch (err) {
                        this.checkoutError = err.message;
                    } finally {
                        this.loading = false;
                    }
                },

                // Sinkronisasi Otomatis Transaksi Offline dari Dexie ke Server
                async syncOfflineSales() {
                    if (!navigator.onLine || !window.posDB || !window.posDB.sync_queue) {
                        return;
                    }

                    try {
                        const queue = await window.posDB.sync_queue.toArray();
                        if (!queue || queue.length === 0) {
                            return;
                        }

                        console.log(`[PWA Sync] Menemukan ${queue.length} transaksi offline di antrean. Memulai sinkronisasi...`);

                        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content 
                            || document.querySelector('input[name="_token"]')?.value 
                            || '';

                        let syncedCount = 0;

                        for (const item of queue) {
                            try {
                                const response = await fetch('/pos', {
                                    method: 'POST',
                                    headers: {
                                        'Accept': 'application/json',
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': csrfToken,
                                        'Authorization': 'Bearer ' + this.getApiToken(),
                                    },
                                    body: JSON.stringify(item.payload),
                                });

                                if (response.ok) {
                                    await window.posDB.sync_queue.delete(item.id);
                                    syncedCount++;
                                    console.log(`[PWA Sync] Transaksi offline ID #${item.id} berhasil disinkronkan ke server.`);
                                } else {
                                    const errorPayload = await response.json().catch(() => ({}));
                                    console.warn(`[PWA Sync] Gagal menyinkronkan transaksi offline ID #${item.id}:`, errorPayload.message || response.statusText);
                                }
                            } catch (itemErr) {
                                console.warn(`[PWA Sync] Koneksi terputus saat sinkronisasi transaksi offline ID #${item.id}:`, itemErr);
                                break;
                            }
                        }

                        if (syncedCount > 0) {
                            console.log(`[PWA Sync] Sinkronisasi selesai: ${syncedCount} transaksi berhasil disinkronkan ke server.`);
                            this.scanNotification = `✓ Berhasil menyinkronkan ${syncedCount} transaksi offline ke server!`;
                            setTimeout(() => {
                                if (this.scanNotification.startsWith('✓ Berhasil')) {
                                    this.scanNotification = '';
                                }
                            }, 5000);
                        }
                    } catch (err) {
                        console.error('[PWA Sync] Kesalahan saat membaca antrean Dexie:', err);
                    }
                },

                // Alias checkout() untuk kemudahan pemanggilan
                async checkout() {
                    return await this.processCheckout();
                },

                allowedReceiptPrintFormats() {
                    return ['thermal_24x14', 'a4', 'letter', 'legal', 'none'];
                },

                loadReceiptPrintFormat() {
                    try {
                        const raw = localStorage.getItem(this.receiptPrintFormatStorageKey) || 'thermal_24x14';
                        if (raw === 'thermal_58' || raw === 'thermal_80') {
                            return 'thermal_24x14';
                        }
                        if (this.allowedReceiptPrintFormats().includes(raw)) {
                            return raw;
                        }
                    } catch (e) {
                        console.warn('[POS] Gagal membaca preferensi cetak:', e);
                    }
                    return 'thermal_24x14';
                },

                persistReceiptPrintFormat() {
                    try {
                        localStorage.setItem(this.receiptPrintFormatStorageKey, this.receiptPrintFormat);
                    } catch (e) {
                        console.warn('[POS] Gagal menyimpan preferensi cetak:', e);
                    }
                },

                receiptPrintPopupFeatures() {
                    const thermal = this.receiptPrintFormat === 'thermal_24x14';
                    const w = thermal ? 620 : 860;
                    const h = thermal ? 420 : 900;
                    return 'width=' + w + ',height=' + h + ',menubar=no,toolbar=no,location=no';
                },

                printReceipt() {
                    if (!this.lastReceiptNumber || String(this.lastReceiptNumber).startsWith('OFFLINE-')) {
                        return;
                    }
                    const params = new URLSearchParams({
                        cash: String(this.lastCashTendered ?? 0),
                        change: String(this.lastChangeDue ?? 0),
                        format: this.receiptPrintFormat === 'none' ? 'thermal_24x14' : this.receiptPrintFormat,
                    });
                    const url = '/pos/receipt/' + encodeURIComponent(this.lastReceiptNumber) + '?' + params.toString();
                    window.open(url, 'PosReceiptPrint', this.receiptPrintPopupFeatures());
                },

                printThermalReceipt() {
                    return this.printReceipt();
                },

                autoPrintReceiptAfterSale() {
                    if (this.receiptPrintFormat === 'none') {
                        return;
                    }
                    if (!this.lastReceiptNumber || String(this.lastReceiptNumber).startsWith('OFFLINE-')) {
                        return;
                    }
                    this.printReceipt();
                },

                // Reset untuk transaksi baru
                resetAfterSale() {
                    this.receiptOpen = false;
                    this.showReceiptModal = false;
                    this.cart = [];
                    this.discountAmount = 0;
                    this.dueDate = '';
                    this.lastReceiptNumber = '';
                    this.lastSale = null;
                    this.searchQuery = '';
                    this.$nextTick(() => {
                        if (this.$refs.barcodeInput) {
                            this.$refs.barcodeInput.focus();
                        }
                    });
                },

                handlePaymentShortcut() {
                    if (this.paymentModalOpen || this.receiptOpen || this.showReceiptModal || this.closeShiftModalOpen || this.expenseModalOpen) return;
                    if (this.cart.length === 0) return;
                    this.openPaymentModal();
                },

                handleEscapeKey() {
                    if (this.receiptOpen || this.showReceiptModal) {
                        this.resetAfterSale();
                    } else if (this.paymentModalOpen) {
                        this.paymentModalOpen = false;
                    } else if (this.closeShiftModalOpen) {
                        this.closeShiftModalOpen = false;
                    } else if (this.expenseModalOpen) {
                        this.expenseModalOpen = false;
                    } else if (this.heldListOpen) {
                        this.heldListOpen = false;
                    }
                },

                formatRupiah(num) {
                    return DecimalMath.rupiah(num);
                }
            };
        }

        // Global aliases for Alpine.js
        window.posApp = posApp;
        window.posSystem = posApp;

        // Inisialisasi Database Offline Dexie
        if (typeof Dexie !== 'undefined') {
            window.posDB = new Dexie('MajuBersamaPOS');
            window.posDB.version(1).stores({
                sync_queue: '++id, payload, status, created_at'
            });
        }

        // Registrasi Service Worker PWA
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/sw.js').then((reg) => {
                    console.log('[PWA] Service Worker terdaftar dengan scope:', reg.scope);
                }).catch((err) => {
                    console.warn('[PWA] Registrasi Service Worker gagal:', err);
                });
            });
        }
    </script>
</body>
</html>
