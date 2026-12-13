<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Script;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class ExportController extends Controller
{
    public function show(Event $event): View
    {
        return view('export.show', $this->data($event));
    }

    public function pdf(Event $event, ?string $section = null)
    {
        abort_if($section !== null && $section !== 'rundown' && ! array_key_exists($section, Script::TYPES), 404);
        $data = $this->data($event);
        $data['section'] = $section ?? 'all';
        if ($section !== null && $section !== 'rundown') {
            $data['script'] = $data['scripts']->get($section);
            abort_unless($data['script'] instanceof Script && filled($data['script']->content), 404, 'Naskah tidak tersedia atau kosong.');
        } elseif ($section === 'rundown') {
            $data['scripts'] = collect();
            $data['script'] = null;
        } else {
            $data['script'] = null;
        }

        $filename = str($event->name)->slug();
        if ($section !== null) {
            $filename = $filename->append('-'.$section);
        }

        $tempDir = storage_path('app/mpdf');
        File::ensureDirectoryExists($tempDir);

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'default_font' => 'dejavusans',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'tempDir' => $tempDir,
        ]);
        $pdf->WriteHTML(view('export.pdf', $data)->render());

        return response()->streamDownload(
            static fn () => print $pdf->Output('', Destination::STRING_RETURN),
            $filename->append('.pdf')->toString(),
            ['Content-Type' => 'application/pdf'],
        );
    }

    private function data(Event $event): array
    {
        Gate::authorize('manage', $event);
        $event->load('sessions', 'speakers');
        $scripts = $event->scripts->keyBy('type');
        $scripts->each(function (Script $script): void {
            $script->content = Script::cleanDraftContent($script->content);
        });

        return ['event' => $event, 'scripts' => $scripts, 'types' => Script::TYPES];
    }
}
