<?php

namespace App\Http\Controllers\Edition;

use App\Http\Controllers\Controller;
use App\Services\Edition\EditionService;
use Illuminate\Http\Response;

/** Page publique ouverte par le QR code d'un document. */
class VerificationController extends Controller
{
    public function __invoke(string $jeton, EditionService $editions): Response
    {
        $resultat = $editions->verifier($jeton);

        return response()
            ->view('edition.verification', ['resultat' => $resultat], $resultat === null ? 404 : 200)
            ->header('X-Robots-Tag', 'noindex')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
