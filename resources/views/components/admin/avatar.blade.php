@props(['name', 'size' => 38])
<span {{ $attributes->merge(['class' => 'avatar-initials table-user-avatar']) }}
      style="width: {{ $size }}px; height: {{ $size }}px; background-color: {{ avatar_color($name) }}">{{ initials($name) }}</span>
