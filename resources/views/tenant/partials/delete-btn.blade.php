{{-- Standalone delete form for one structure entity. Expects $type and $id. --}}
<form method="POST" action="{{ route('structure.destroy', ['type' => $type, 'id' => $id]) }}" class="inline-form">
    @csrf
    @method('DELETE')
    <button class="btn btn-sm btn-ghost" title="Remove"><x-icon name="trash" size="14"/></button>
</form>
