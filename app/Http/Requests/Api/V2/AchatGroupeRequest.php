<?php

namespace App\Http\Requests\Api\V2;

use App\Enums\LienRelationAutrePersonneTicket;
use App\Services\V2\AchatGroupeService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AchatGroupeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $pourUnTiers = 'required_if:passengers.*.is_for_self,false';

        return [
            'phone_number' => 'required|string|min:8|max:15',
            'otp' => 'required|string|size:6',
            'trip_id' => 'required|string|exists:voyage_instances,id',
            'trip_type' => 'required|in:one-way,round-trip',
            'promo_code' => 'nullable|string|max:50',
            'expected_total' => 'nullable|integer|min:0',
            'passengers' => 'required|array|min:1|max:'.AchatGroupeService::MAX_PASSAGERS,
            'passengers.*.seat_number' => 'required|integer|min:1|distinct',
            'passengers.*.is_for_self' => 'required|boolean',
            'passengers.*.first_name' => [$pourUnTiers, 'nullable', 'string', 'max:255'],
            'passengers.*.last_name' => [$pourUnTiers, 'nullable', 'string', 'max:255'],
            'passengers.*.sexe' => [$pourUnTiers, 'nullable', 'in:Homme,Femme,Autre'],
            'passengers.*.lien_relation' => [$pourUnTiers, 'nullable', Rule::in(LienRelationAutrePersonneTicket::values())],
            'passengers.*.phone' => 'nullable|string|max:30',
            'passengers.*.numero_identifiant' => 'nullable|string|max:10',
            'passengers.*.email' => 'nullable|email|max:255',
            'passengers.*.note' => 'nullable|string|max:500',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $pourSoi = collect((array) $this->input('passengers'))
                ->filter(fn ($p): bool => filter_var($p['is_for_self'] ?? false, FILTER_VALIDATE_BOOL));

            if ($pourSoi->count() > 1) {
                $validator->errors()->add('passengers', 'Un seul billet peut être à votre nom.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'passengers.max' => 'Vous pouvez acheter au maximum :max billets à la fois.',
            'passengers.*.seat_number.distinct' => 'Le même siège est choisi deux fois.',
            'passengers.*.first_name.required_if' => 'Le prénom de chaque passager est requis.',
            'passengers.*.last_name.required_if' => 'Le nom de chaque passager est requis.',
            'passengers.*.sexe.required_if' => 'Le sexe de chaque passager est requis.',
            'passengers.*.lien_relation.required_if' => 'Votre lien avec chaque passager est requis.',
            'passengers.*.email.email' => "L'adresse email d'un passager n'est pas valide.",
        ];
    }
}
