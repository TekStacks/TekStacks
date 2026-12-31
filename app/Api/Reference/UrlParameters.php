<?php

namespace App\Api\Reference;

use Knuckles\Camel\Extraction\ExtractedEndpointData;
use Knuckles\Scribe\Extracting\Strategies\Strategy;

/**
 * Every route parameter in the API reference, described once, with a real id from the demo company as its example
 * (`php artisan api:reference`). Only Scribe loads this, so it exists only where Scribe is installed (local).
 */
final class UrlParameters extends Strategy
{
    private const DESCRIPTIONS = [
        'asset' => 'The equipment\'s id (`ast_...`).',
        'contract' => 'The warranty contract\'s id (`wct_...`).',
        'employee' => 'The employee\'s id (`emp_...`).',
        'service' => 'The service\'s id (`svc_...`).',
        'software' => 'The software\'s id (`sfw_...`).',
        'license' => 'The license\'s id (`lic_...`).',
        'seat' => 'The seat\'s id (`set_...`).',
        'vlan' => 'The VLAN\'s id (`vln_...`).',
        'subnet' => 'The subnet\'s id (`sub_...`).',
        'range' => 'The named range\'s id (`ipr_...`).',
        'address' => 'The recorded address\'s id (`ipa_...`).',
        'circuit' => 'The circuit\'s id (`cir_...`).',
        'privateNetwork' => 'The private network\'s id (`pvn_...`).',
        'publishedService' => 'The published service\'s id (`pub_...`).',
        'cluster' => 'The cluster\'s id (`cls_...`).',
        'link' => 'The link\'s id (`lnk_...`).',
        'machine' => 'The virtual machine\'s id (`vm_...`).',
        'room' => 'The room\'s id (`rom_...`).',
        'powerCircuit' => 'The power circuit\'s id (`pwc_...`).',
        'rack' => 'The rack\'s id (`rck_...`).',
        'item' => 'The rack item\'s id (`rki_...`).',
        'lag' => 'The link aggregation group\'s id (`lag_...`).',
        'feed' => 'The power feed\'s id (`pwf_...`).',
        'cable' => 'The cable\'s id (`con_...`).',
        'number' => 'The port number, from 1.',
        'space' => 'The documentation space\'s id (`spc_...`).',
        'doc' => 'The documentation page\'s id (`doc_...`).',
        'revision' => 'The revision\'s id (`rev_...`).',
        'attachment' => 'The attachment\'s id (`att_...`).',
        'upload_request' => 'The upload request\'s id (`upr_...`).',
        'file' => 'The file\'s id (`fil_...`).',
        'version' => 'The file version\'s id (`fiv_...`).',
        'upload' => 'The token step one answered with.',
        'index' => 'The piece\'s number, from 0, in order.',
        'checklist' => 'The checklist\'s id (`chk_...`).',
        'step' => 'The step\'s id (`cki_...`).',
        'change' => 'The change\'s id (`chg_...`).',
        'task' => 'The task\'s id (`tsk_...`).',
        'update' => 'The incoming update\'s id (`inc_...`).',
        'location' => 'The location\'s id (`loc_...`).',
        'department' => 'The department\'s id (`dep_...`).',
        'accessory' => 'The accessory\'s id (`acc_...`).',
        'vendor' => 'The vendor\'s id (`ven_...`).',
        'status' => 'The status\'s id (`sts_...`).',
        'type' => 'The equipment type\'s id (`typ_...`).',
        'make' => 'The make\'s id (`mfr_...`).',
        'field' => 'The custom field\'s id (`fld_...`).',
        'series' => 'The tag series\' id (`tgs_...`).',
    ];

    public function __invoke(ExtractedEndpointData $endpointData, array $settings = []): ?array
    {
        preg_match_all('/\{(\w+)\??\}/', $endpointData->uri, $matches);
        $ids = app(ExampleIds::class);

        $parameters = [];
        foreach ($matches[1] as $name) {
            $integer = in_array($name, ['number', 'index'], true);
            $parameters[$name] = [
                'name' => $name,
                'description' => self::DESCRIPTIONS[$name] ?? '',
                'required' => true,
                'type' => $integer ? 'integer' : 'string',
                'example' => $integer ? (int) $ids->get($name) : $ids->get($name),
            ];
        }

        return $parameters;
    }
}
