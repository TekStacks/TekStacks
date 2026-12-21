@props(['preheader' => null])
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ config('app.name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<meta name="x-apple-disable-message-reformatting">
{{-- Outlook on Windows otherwise scales images and tables differently at display scaling above 100%. --}}
<!--[if mso]>
<xml><o:OfficeDocumentSettings><o:AllowPNG/><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml>
<![endif]-->
<style>
@media only screen and (max-width: 620px) {
.content, .header, .body, .inner-body, .footer, .inner-body .content-cell { width: 100% !important; }
.content-cell { padding: 24px !important; }
.header { padding-top: 12px !important; padding-left: 12px !important; padding-right: 12px !important; }
.body-cell { padding-top: 12px !important; padding-left: 12px !important; padding-right: 12px !important; }
}

@media only screen and (max-width: 500px) {
.button { display: block !important; width: 100% !important; text-align: center !important; }
}
</style>
{!! $head ?? '' !!}
</head>
<body bgcolor="#f1f5f9">
@if (filled($preheader))
{{-- The inbox preview line; hidden in the mail itself, padded so the client does not pull body text after it. --}}
<div class="preheader" style="display: none; max-height: 0; overflow: hidden; mso-hide: all; font-size: 1px; line-height: 1px; color: #f1f5f9; opacity: 0;">{{ $preheader }}{!! str_repeat('&#847;&zwnj;&nbsp;', 60) !!}</div>
@endif

{{-- Every box is a table cell with its color as an attribute and in CSS, and its width as an attribute:
     Outlook's Word engine drops div widths, table margins and CSS only backgrounds. --}}
<table class="wrapper" width="100%" bgcolor="#f1f5f9" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center" valign="top" bgcolor="#f1f5f9">
<table class="content" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}

<!-- Email Body -->
<tr>
<td class="body body-cell" width="600" style="padding-top: 24px;">
<table class="inner-body" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<!-- Body content -->
<tr>
<td class="content-cell" width="600" bgcolor="#ffffff">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
