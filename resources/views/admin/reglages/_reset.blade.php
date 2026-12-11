@if ($canEdit)
    <form method="POST" action="{{ route('admin.reglages.reset', $id) }}" id="reset-{{ $id }}" hidden>
        @csrf @method('DELETE')
    </form>
@endif
