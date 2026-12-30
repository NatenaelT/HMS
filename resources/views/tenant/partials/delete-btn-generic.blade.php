{{-- Standalone delete form for any resource. Expects $route (full action URL). --}}
<form method="POST" action="{{ $route }}" class="inline-form" onsubmit="return confirm('Remove this item?')">
    @csrf
    @method('DELETE')
    <button class="btn btn-sm btn-ghost" title="Remove"><x-icon name="trash" size="14"/></button>
</form>
