<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Models\Source;
use Webkul\WebForm\Models\WebForm;
use Webkul\WebForm\Models\WebFormAttribute;

/**
 * A lead from a form without a "Source" field gets the web form source. The installer seeds the
 * source names in the installation locale, and the lookup by the English "Web Form" gave every
 * such lead the first source on other installs.
 */
uses(DatabaseTransactions::class);

it('gives a web form lead the web form source seeded in the installation locale', function () {
    /**
     * The sources as the installer seeds them on a Spanish install.
     */
    Source::query()->delete();

    foreach (['email', 'web', 'web-form', 'phone', 'direct'] as $index => $key) {
        Source::forceCreate([
            'id' => $index + 1,
            'name' => trans('installer::app.seeders.lead.source.'.$key, [], 'es'),
        ]);
    }

    $webFormSource = Source::find(3);

    expect($webFormSource->name)->toBe('Formulario Web');

    securityTestPipeline();

    $webForm = WebForm::create([
        'form_id' => bin2hex(random_bytes(8)),
        'title' => 'Contacto',
        'submit_button_label' => 'Enviar',
        'submit_success_action' => 'message',
        'submit_success_content' => 'Gracias.',
        'create_lead' => 1,
    ]);

    foreach (['leads.title', 'persons.name', 'persons.emails'] as $sortOrder => $qualified) {
        [$entityType, $code] = explode('.', $qualified, 2);

        WebFormAttribute::create([
            'name' => $code,
            'is_required' => 0,
            'is_hidden' => 0,
            'sort_order' => $sortOrder + 1,
            'attribute_id' => webFormAttributeFor($entityType, $code)->id,
            'web_form_id' => $webForm->id,
        ]);
    }

    $this->post('/web-forms/forms/'.$webForm->id, [
        'leads' => ['title' => 'Consulta desde el formulario'],
        'persons' => [
            'name' => 'Visitante',
            'emails' => [['value' => 'visitante-'.bin2hex(random_bytes(4)).'@example.invalid', 'label' => 'work']],
        ],
    ]);

    $lead = Lead::where('title', 'Consulta desde el formulario')->first();

    expect($lead)->not->toBeNull();

    expect($lead->lead_source_id)->toBe($webFormSource->id);
});
