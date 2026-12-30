@extends('layouts.app')
@section('title', 'Platform · Master data')

@section('content')
    <div class="page-head">
        <div>
            <h1>Master data</h1>
            <p class="muted">Reference catalogues shared across the platform — business categories, currencies, languages, tax categories and more. English and Amharic.</p>
        </div>
    </div>

    <x-help area="platform.masterdata" />

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert--err">{{ $errors->first() }}</div>@endif

    <div class="grid" style="grid-template-columns:minmax(200px,240px) 1fr;gap:var(--space-4);align-items:start">
        {{-- Catalogue list --}}
        <div class="card stack">
            <h2 class="muted small">Catalogues</h2>
            <nav class="catalog-nav">
                @foreach ($catalogs as $key => $label)
                    <a class="catalog-nav__item {{ $key === $active ? 'is-active' : '' }}" href="{{ route('platform.masterdata', ['catalog' => $key]) }}">
                        {{ $label }} <span class="muted small">{{ $counts[$key] ?? 0 }}</span>
                    </a>
                @endforeach
            </nav>
        </div>

        {{-- Selected catalogue --}}
        <div class="stack">
            <div class="card stack">
                <h2>{{ $catalogs[$active] }}</h2>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Code</th><th>Label (EN)</th><th>Label (AM)</th><th>Order</th><th>Active</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($items as $item)
                                <tr>
                                    <td><code class="muted">{{ $item->code }}</code></td>
                                    <td>
                                        <form method="POST" action="{{ route('platform.masterdata.update', $item->id) }}" class="form-row form-row--inline inline-form" id="f{{ $item->id }}">
                                            @csrf @method('PUT')
                                            <input type="text" name="label" value="{{ $item->label }}" required aria-label="Label">
                                    </td>
                                    <td><input type="text" name="label_am" value="{{ $item->label_am }}" form="f{{ $item->id }}" dir="auto" aria-label="Amharic label"></td>
                                    <td><input type="number" name="sort_order" value="{{ $item->sort_order }}" form="f{{ $item->id }}" style="max-width:5rem" aria-label="Sort order"></td>
                                    <td><input type="checkbox" name="is_active" value="1" form="f{{ $item->id }}" @checked($item->is_active) aria-label="Active"></td>
                                    <td class="num">
                                        <button class="btn btn-sm btn-accent" form="f{{ $item->id }}">Save</button>
                                        </form>
                                        @include('tenant.partials.delete-btn-generic', ['route' => route('platform.masterdata.destroy', $item->id)])
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="muted">No items yet. Add the first below.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card stack">
                <h2>Add to {{ $catalogs[$active] }}</h2>
                <form method="POST" action="{{ route('platform.masterdata.store', ['catalog' => $active]) }}" class="form-row">
                    @csrf
                    <div class="field"><label>Label (English)</label><input type="text" name="label" required></div>
                    <div class="field"><label>Label (Amharic)</label><input type="text" name="label_am" dir="auto"></div>
                    <div class="field"><label>Code (optional)</label><input type="text" name="code" placeholder="auto from label"></div>
                    <div class="btn-row"><button class="btn btn-accent"><x-icon name="plus" size="16"/> Add</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection
