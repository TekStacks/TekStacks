@props(['url'])
<tr>
{{-- The logo alone in the page column, on the page color: Outlook's dark mode repaints a dark cell light,
     but never the navy plate baked into the image. --}}
<td class="header" width="600" align="center">
<a href="{{ $url }}" style="display: block; color: #0b1220; text-decoration: none;">
{{-- The apex URL on purpose, since asset() would take the sending host. Sized inline because Outlook ignores
     CSS width; with images off, the short alt shows in dark text on the page color.
     The ?v= hash changes with the image, since Gmail's image proxy caches by URL. --}}
<img src="{{ rtrim(config('app.url'), '/') }}/images/email/header.png?v={{ substr(md5_file(public_path('images/email/header.png')), 0, 8) }}" class="logo" width="600" height="120" alt="TekStacks"
     style="display: block; width: 100%; max-width: 600px; height: auto; max-height: none; border: 0; margin: 0 auto; color: #0b1220; font-size: 22px; font-weight: bold; text-align: center;">
</a>
</td>
</tr>
