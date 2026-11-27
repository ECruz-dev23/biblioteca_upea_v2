@if ($errors->any())
    <div class="alerta alerta-error">
        <ul style="margin: 0; padding-left: 18px;">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if (session('error'))
    <div class="alerta alerta-error">
        {{ session('error') }}
    </div>
@endif