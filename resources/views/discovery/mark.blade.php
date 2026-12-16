<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 52 52">
    <rect width="52" height="52" rx="7" fill="{{ $brand['ink'] }}"/>
    @if($mark === 'B')
        <path stroke="{{ $brand['accent'] }}" stroke-width="2" fill="none" d="M12 8H29C45 8 44 25 27 25H20V8M12 44H30C48 44 46 25 29 25H15V8M15 25V44H20V25"/>
    @else
        <text x="26" y="27" font-size="{{ [1=>38,2=>26,3=>19,4=>15][mb_strlen($mark)] ?? 16 }}" font-family="Georgia,serif" text-anchor="middle" dominant-baseline="central" fill="{{ $brand['accent'] }}">{{ $mark }}</text>
    @endif
</svg>
