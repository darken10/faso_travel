<?php

namespace App\Http\Controllers\Compagnie;

use App\Http\Controllers\Controller;
use App\Models\Colis\Colis;
use App\Services\Colis\ColisPieceService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Affiche la photo d'une pièce d'identité à qui peut remettre ce colis. */
class PhotoPieceController extends Controller
{
    public function __invoke(Request $request, int $colis, string $face, ColisPieceService $pieces): Response
    {
        $colis = Colis::ofCompagnie((int) $request->user()->compagnie_id)->with('piece')->findOrFail($colis);
        // Exigé même en mode observation : une pièce d'identité ne se montre pas par défaut.
        abort_unless($request->user()->hasPermission('colis.envoi.deliver', $colis), 403);
        $image = $pieces->lirePhoto($colis, $face);
        abort_if($image === null, 404);

        return response($image, 200, [
            'Content-Type' => (new \finfo(FILEINFO_MIME_TYPE))->buffer($image) ?: 'application/octet-stream',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
