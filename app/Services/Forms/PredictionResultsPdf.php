<?php

namespace App\Services\Forms;

use App\Services\Exports\ExportDocument;
use App\Services\Exports\ExportPdf;
use App\Support\Locale;
use App\Support\PhoneNumber;
use Illuminate\Support\Str;
use Packstub\FormBuilder\Models\Form;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The ranking of a race prediction form (PredictionResults) as a PDF in one language, through the same
 * template and logo as every other admin export. Mobile numbers are partly hidden unless asked for in
 * full: the file is easily passed on.
 */
class PredictionResultsPdf
{
    public function __construct(
        private readonly PredictionResults $results,
        private readonly ExportPdf $pdf,
    ) {}

    public function download(Form $form, string $locale, bool $fullNumbers): StreamedResponse
    {
        return response()->streamDownload(function () use ($form, $locale, $fullNumbers): void {
            echo Locale::within($locale, fn (): string => $this->pdf->render($this->document($form, $fullNumbers)));
        }, Str::slug($form->slug.'-results-'.now()->format('Y-m-d')).'-'.$locale.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    /** Built in the current language (call it inside Locale::within). */
    public function document(Form $form, bool $fullNumbers): ExportDocument
    {
        $races = $this->results->races($form);
        $ranking = $this->results->ranking($form);
        $total = count($ranking);

        $rows = array_map(fn (array $row): array => [
            (string) $row['rank'],
            $row['name'],
            $fullNumbers ? $row['mobile'] : self::mask($row['mobile']),
            ...array_map(fn (array $race): string => (string) ($row['points'][$race['key']] ?? '–'), $races),
            (string) $row['total'],
        ], array_slice($ranking, 0, ExportPdf::MAX_ROWS));

        return new ExportDocument(
            ExportDocument::TABLE,
            __('admin_race_predictions.results.title', ['form' => (string) $form->name]),
            null,
            [
                __('admin_race_predictions.results.pdf.finished') => __('admin_race_predictions.results.pdf.finished_of', ['done' => $this->results->finished($form), 'total' => count($races)]),
                __('admin_race_predictions.results.pdf.entries') => $total > count($rows)
                    ? __('admin_race_predictions.results.pdf.showing', ['shown' => count($rows), 'total' => $total])
                    : (string) $total,
                __('admin_race_predictions.results.pdf.points') => __('admin_race_predictions.results.points_rule'),
                __('admin_export.generated') => now(RacePredictions::timezone())->format('Y-m-d H:i'),
            ],
            [
                __('admin_race_predictions.results.rank'),
                __('admin_race_predictions.fields.name'),
                __('admin_race_predictions.fields.mobile'),
                ...array_map(fn (array $race): string => Str::before($race['label'], ' - '), $races),
                __('admin_race_predictions.results.total'),
            ],
            fn (): array => $rows,
            // the entries line above says when the list is cut (the template's own note points to a CSV we do not have)
            count($rows),
        );
    }

    /** "9•••••67": the first digit and the last two, however the number was typed. */
    public static function mask(string $mobile): string
    {
        $digits = preg_replace('/\D/', '', (string) (PhoneNumber::normalize($mobile) ?? ''));
        $digits = strlen($digits) === 11 && str_starts_with($digits, '968') ? substr($digits, 3) : $digits;

        return match (true) {
            trim($mobile) === '' => '',
            strlen($digits) < 6 => '•••••',
            default => $digits[0].'•••••'.substr($digits, -2),
        };
    }
}
