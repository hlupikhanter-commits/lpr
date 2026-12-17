<label>Короткая ссылка
    <select name="link_id">
        <option value="">Все ссылки</option>
        @foreach($links as $link)
            <option value="{{ $link->id }}" @selected(($filters['link_id'] ?? '') == $link->id)>{{ $link->title }} · {{ $link->code }}{{ $link->trashed() ? ' (удалена)' : '' }}</option>
        @endforeach
    </select>
</label>
