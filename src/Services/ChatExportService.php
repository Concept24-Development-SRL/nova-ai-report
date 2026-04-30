<?php

namespace Concept24\NovaAiReport\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Concept24\NovaAiReport\Models\Message;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChatExportService
{
    /**
     * @param  array<int, array{message: Message, type: string, image: string|null}>  $items
     */
    public function generate(string $format, string $title, array $items): StreamedResponse
    {
        return match ($format) {
            'pdf'  => $this->pdf($title, $items),
            'docx' => $this->docx($title, $items),
        };
    }

    private function pdf(string $title, array $items): StreamedResponse
    {
        $html = view('nova-ai-report::export-chat', compact('title', 'items'))->render();

        $pdf = Pdf::loadHTML($html)
            ->setPaper('a4')
            ->setOptions([
                'defaultFont'          => 'DejaVu Sans',
                'isRemoteEnabled'      => false,
                'isHtml5ParserEnabled' => true,
            ]);

        $filename = Str::slug($title ?: 'export').'.pdf';

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
    }

    private function docx(string $title, array $items): StreamedResponse
    {
        $word = new PhpWord;
        $word->setDefaultFontName('Arial');
        $word->setDefaultFontSize(11);

        $section = $word->addSection([
            'marginTop'    => 1000,
            'marginBottom' => 1000,
            'marginLeft'   => 1000,
            'marginRight'  => 1000,
        ]);

        $section->addText(
            $title,
            ['bold'      => true, 'size' => 16],
            ['alignment' => Jc::START, 'spaceAfter' => 240],
        );

        foreach ($items as $item) {
            if ($item['type'] === 'chart' && $item['image']) {
                $this->addImageToSection($section, $item['image']);
            } else {
                $this->addTextToSection($section, $item['message']->content ?? '');
            }
            $section->addTextBreak(1);
        }

        $filename = Str::slug($title ?: 'export').'.docx';
        $tmpPath  = tempnam(sys_get_temp_dir(), 'nar_export_').'.docx';

        $writer = IOFactory::createWriter($word, 'Word2007');
        $writer->save($tmpPath);

        return response()->streamDownload(function () use ($tmpPath) {
            readfile($tmpPath);
            @unlink($tmpPath);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }

    private function addTextToSection(mixed $section, string $markdown): void
    {
        $html  = Str::markdown($markdown);
        $plain = strip_tags($html);

        foreach (explode("\n", trim($plain)) as $line) {
            $line = trim($line);
            if ($line !== '') {
                $section->addText(htmlspecialchars($line));
            }
        }
    }

    private function addImageToSection(mixed $section, string $base64): void
    {
        $data = (string) preg_replace('/^data:image\/\w+;base64,/', '', $base64);
        $tmp  = tempnam(sys_get_temp_dir(), 'nar_img_').'.png';
        file_put_contents($tmp, base64_decode($data));

        try {
            $section->addImage($tmp, [
                'width'     => 450,
                'height'    => 250,
                'alignment' => Jc::START,
            ]);
        } finally {
            @unlink($tmp);
        }
    }
}
