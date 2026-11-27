<select name="orden" class="select-orden" title="Ordenar por" onchange="this.form.submit()">
    @foreach ($opciones as $valor => $texto)
        <option value="{{ $valor }}" @selected($orden === $valor)>{{ $texto }}</option>
    @endforeach
</select>
