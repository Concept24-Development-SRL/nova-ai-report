{{-- packages/concept24/nova-ai-report/resources/views/export-chat.blade.php --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
* { box-sizing: border-box; }
body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10.5pt; color: #1f2937; margin: 24px; line-height: 1.6; }
h1 { font-size: 15pt; font-weight: bold; color: #111827; margin: 0 0 20px 0; padding-bottom: 10px; border-bottom: 2px solid #e5e7eb; }
.item { margin-bottom: 24px; padding-bottom: 24px; border-bottom: 1px solid #e5e7eb; }
.item:last-child { border-bottom: none; }
p { margin: 0 0 8px 0; }
strong, b { font-weight: bold; }
em, i { font-style: italic; }
ul, ol { margin: 4px 0 8px 16px; padding: 0; }
li { margin-bottom: 3px; }
h2 { font-size: 12pt; font-weight: bold; margin: 10px 0 6px 0; }
h3 { font-size: 11pt; font-weight: bold; margin: 8px 0 4px 0; }
img { max-width: 100%; height: auto; display: block; margin: 4px 0; }
table { width: 100%; border-collapse: collapse; font-size: 9pt; margin: 8px 0; }
th { background: #f3f4f6; text-align: left; padding: 5px 8px; border-bottom: 2px solid #d1d5db; font-weight: bold; }
td { padding: 4px 8px; border-bottom: 1px solid #f0f0f0; }
tr:nth-child(even) td { background: #fafafa; }
code { font-family: monospace; background: #f3f4f6; padding: 1px 4px; border-radius: 3px; font-size: 9pt; }
pre { background: #f3f4f6; padding: 8px; border-radius: 4px; font-size: 9pt; white-space: pre-wrap; }
blockquote { border-left: 3px solid #d1d5db; margin: 8px 0; padding-left: 12px; color: #6b7280; }
</style>
</head>
<body>
<h1>{{ $title }}</h1>
@foreach ($items as $item)
<div class="item">
@if ($item['type'] === 'chart' && $item['image'])
<img src="{{ $item['image'] }}">
@else
{!! \Illuminate\Support\Str::markdown($item['message']->content ?? '') !!}
@endif
</div>
@endforeach
</body>
</html>
