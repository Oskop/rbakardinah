<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
            <div>
                <h2 class="font-bold text-xl text-gray-800 leading-tight flex items-center gap-2">
                    <span>{{ $menuIcon }}</span>
                    <span>Edit {{ $featureName }}</span>
                </h2>
                <p class="text-xs text-gray-500 mt-0.5">{{ $innovation->title }}</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.innovations.show', $innovation) }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 rounded-xl text-xs font-bold transition">
                    <span>👁️ Detail</span>
                </a>
                <a href="{{ route('admin.innovations.index') }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 rounded-xl text-xs font-bold transition">
                    <span>← Kembali</span>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('admin.innovations.update', $innovation) }}" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                @include('admin.innovations._form', ['submitLabel' => 'Simpan Perubahan'])
            </form>
        </div>
    </div>
</x-app-layout>
