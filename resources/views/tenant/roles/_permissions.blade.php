{{-- Permission picker grouped by module. Expects $permissionsByModule and $selected (array of keys). --}}
<div class="perm-grid">
    @foreach ($permissionsByModule as $module => $perms)
        <fieldset class="perm-group">
            <legend>{{ $module }}</legend>
            @foreach ($perms as $perm)
                <label class="perm-option">
                    <input type="checkbox" name="permissions[]" value="{{ $perm->key }}" @checked(in_array($perm->key, $selected, true))>
                    <span>{{ $perm->description }}</span>
                </label>
            @endforeach
        </fieldset>
    @endforeach
</div>
