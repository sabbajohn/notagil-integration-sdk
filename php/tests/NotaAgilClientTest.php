<?php

namespace NotaAgil\Integration\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use NotaAgil\Integration\NfseNacionalCanonicalContract;
use NotaAgil\Integration\NfseNacionalContractException;
use NotaAgil\Integration\NotaAgilApiException;
use NotaAgil\Integration\NotaAgilClient;
use PHPUnit\Framework\TestCase;

class NotaAgilClientTest extends TestCase
{
    public function test_create_document_by_operation_sends_idempotency_key_and_bearer_token(): void
    {
        $history = [];
        $client = $this->client([new Response(202, [], json_encode(['data' => ['id' => '1']]))], $history);

        $response = $client->createDocumentByOperation('10', 'VENDA_BALCAO', [
            'external_id' => 'erp-1',
            'document_type' => 'nfce',
            'snapshot' => ['items' => []],
        ], 'idem-1');

        $this->assertSame(['id' => '1'], $response);
        $request = $history[0]['request'];
        $this->assertSame('Bearer test-token', $request->getHeaderLine('Authorization'));
        $this->assertSame('idem-1', $request->getHeaderLine('Idempotency-Key'));
        $this->assertSame('/api/v1/integrations/company/10/documents/VENDA_BALCAO', $request->getUri()->getPath());
    }

    public function test_operation_code_document_methods_use_snapshot_contract_paths(): void
    {
        $history = [];
        $client = $this->client([
            new Response(200, [], json_encode(['data' => ['resolution_status' => 'resolved']])),
            new Response(202, [], json_encode(['data' => ['id' => '1']])),
        ], $history);

        $snapshotRequest = [
            'external_id' => 'erp-1',
            'document_type' => 'nfe',
            'snapshot' => [
                'fiscal_environment' => 'homologacao',
                'document_data' => ['numero' => '1'],
                'items' => [
                    ['description' => 'Produto', 'quantity' => 1, 'unit_price' => 10],
                ],
            ],
        ];

        $preview = $client->previewDocumentByOperation('10', 'VENDA_NORMAL', $snapshotRequest);
        $created = $client->createDocumentByOperation('10', 'VENDA_NORMAL', $snapshotRequest, 'idem-operation-1');

        $this->assertSame(['resolution_status' => 'resolved'], $preview);
        $this->assertSame(['id' => '1'], $created);
        $this->assertSame('/api/v1/integrations/company/10/documents/VENDA_NORMAL/preview', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/api/v1/integrations/company/10/documents/VENDA_NORMAL', $history[1]['request']->getUri()->getPath());
        $this->assertSame('idem-operation-1', $history[1]['request']->getHeaderLine('Idempotency-Key'));
        $this->assertStringContainsString('"snapshot"', (string) $history[1]['request']->getBody());
    }

    public function test_api_errors_throw_typed_exception(): void
    {
        $history = [];
        $payload = [
            'message' => 'Escopo insuficiente.',
            'rejection_reason' => 'Duplicidade de NF-e',
            'errors' => [['code' => '539', 'message' => 'Duplicidade de NF-e']],
        ];
        $client = $this->client([new Response(403, [], json_encode($payload))], $history);

        try {
            $client->companies();
            $this->fail('Expected NotaAgilApiException.');
        } catch (NotaAgilApiException $exception) {
            $this->assertSame(403, $exception->statusCode);
            $this->assertSame($payload, $exception->payload);
            $this->assertSame($payload['errors'], $exception->errors);
            $this->assertSame('Duplicidade de NF-e', $exception->rejectionReason);
            $this->assertSame('Escopo insuficiente.', $exception->getMessage());
        }
    }

    public function test_companies_accepts_legacy_filters_on_singular_company_endpoint(): void
    {
        $history = [];
        $client = $this->client([new Response(200, [], json_encode(['data' => [['id' => '10']]]))], $history);

        $companies = $client->companies(['cnpj' => '12345678000199']);

        $this->assertSame([['id' => '10']], $companies);
        $this->assertSame('/api/v1/integrations/company', $history[0]['request']->getUri()->getPath());
        $this->assertSame('', $history[0]['request']->getUri()->getQuery());
    }

    public function test_public_docs_methods_expose_openapi_and_swagger_urls(): void
    {
        $history = [];
        $payload = json_encode([
            'data' => [
                'enabled' => true,
                'openapi_url' => '/api/v1/integrations/openapi.yaml',
                'swagger_url' => '/api/v1/integrations/docs',
            ],
        ]);
        $client = $this->client([
            new Response(200, [], $payload),
            new Response(200, [], $payload),
            new Response(200, [], $payload),
        ], $history);

        $docs = $client->publicDocs();

        $this->assertTrue((bool) ($docs['enabled'] ?? false));
        $this->assertSame('/api/v1/integrations/openapi.yaml', $docs['openapi_url']);
        $this->assertSame('/api/v1/integrations/openapi.yaml', $client->publicOpenApiUrl());
        $this->assertSame('/api/v1/integrations/docs', $client->publicSwaggerUrl());
        $this->assertSame('/api/public/docs', $history[0]['request']->getUri()->getPath());
    }

    public function test_normalize_document_response_promotes_canonical_fields_from_legacy_aliases(): void
    {
        $normalized = NotaAgilClient::normalizeDocumentResponse([
            'status' => 'authorized',
            'legacy_aliases' => [
                'type' => 'nfce',
                'serie' => '5',
                'numero' => '5001',
                'chave_acesso' => 'CHAVE-5001',
                'protocolo' => 'PROTO-5001',
                'autorizado_em' => '2026-06-08T10:00:00-03:00',
                'status_operacional' => 'completed',
                'status_fiscal' => 'authorized',
            ],
        ]);

        $this->assertSame('nfce', $normalized['document_type']);
        $this->assertSame('5', $normalized['series']);
        $this->assertSame('5001', $normalized['number']);
        $this->assertSame('CHAVE-5001', $normalized['access_key']);
        $this->assertSame('PROTO-5001', $normalized['protocol']);
        $this->assertSame('2026-06-08T10:00:00-03:00', $normalized['authorized_at']);
        $this->assertSame('completed', $normalized['operational_status']);
        $this->assertSame('authorized', $normalized['fiscal_status']);
    }

    public function test_fiscal_management_methods_use_company_scoped_paths(): void
    {
        $history = [];
        $client = $this->client([
            new Response(200, [], json_encode(['data' => [['id' => 'rate-1']]])),
            new Response(200, [], json_encode(['data' => [['id' => 'emitter-1']]])),
            new Response(201, [], json_encode(['data' => ['id' => 'rule-1']])),
            new Response(201, [], json_encode(['data' => ['id' => 'assignment-1']])),
            new Response(200, [], json_encode(['data' => ['deleted' => true]])),
            new Response(200, [], json_encode(['data' => ['deleted' => true]])),
        ], $history);

        $rates = $client->rateReferences('10', ['tax_type' => 'ibs', 'uf' => 'SC']);
        $emitters = $client->emitterProfiles('10');
        $rule = $client->createTaxRuleSet('10', [
            'code' => 'IBS-SC',
            'name' => 'IBS SC',
            'rule_scope_type' => 'product',
            'valid_from' => '2026-01-01',
        ]);
        $assignment = $client->createProfileAssignment('10', [
            'profile_id' => '11',
            'operation_profile_id' => '12',
        ]);
        $deleted = $client->deleteOperationProfile('10', '99');
        $deletedEmitter = $client->deleteEmitterProfile('10', '77');

        $this->assertSame([['id' => 'rate-1']], $rates);
        $this->assertSame([['id' => 'emitter-1']], $emitters);
        $this->assertSame(['id' => 'rule-1'], $rule);
        $this->assertSame(['id' => 'assignment-1'], $assignment);
        $this->assertSame(['deleted' => true], $deleted);
        $this->assertSame(['deleted' => true], $deletedEmitter);
        $this->assertSame('/api/v1/integrations/company/10/fiscal/rate-references', $history[0]['request']->getUri()->getPath());
        $this->assertSame('tax_type=ibs&uf=SC', $history[0]['request']->getUri()->getQuery());
        $this->assertSame('/api/v1/integrations/company/10/fiscal/emitter-profiles', $history[1]['request']->getUri()->getPath());
        $this->assertSame('POST', $history[2]['request']->getMethod());
        $this->assertSame('/api/v1/integrations/company/10/fiscal/tax-rule-sets', $history[2]['request']->getUri()->getPath());
        $this->assertSame('/api/v1/integrations/company/10/fiscal/profile-assignments', $history[3]['request']->getUri()->getPath());
        $this->assertSame('DELETE', $history[4]['request']->getMethod());
        $this->assertSame('/api/v1/integrations/company/10/fiscal/operation-profiles/99', $history[4]['request']->getUri()->getPath());
        $this->assertSame('/api/v1/integrations/company/10/fiscal/emitter-profiles/77', $history[5]['request']->getUri()->getPath());
    }

    public function test_document_download_and_operational_helpers_use_public_paths(): void
    {
        $history = [];
        $client = $this->client([
            new Response(200, [
                'Content-Type' => 'application/xml',
                'Content-Disposition' => 'attachment; filename="nfce.xml"',
            ], '<xml />'),
            new Response(200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="nfce.pdf"',
            ], 'pdf-binary'),
            new Response(200, [], json_encode(['data' => ['status' => 'blocked']])),
            new Response(200, [], json_encode(['data' => [['id' => 'cfop-1']]])),
            new Response(201, [], json_encode(['data' => ['id' => 'schedule-1']])),
        ], $history);

        $download = $client->downloadDocumentXml('erp-1', '10');
        $pdf = $client->downloadDocumentPdf('erp-1', '10');
        $readiness = $client->readiness('10');
        $cfops = $client->cfops('10');
        $schedule = $client->createSchedule(['tipo' => 'unica', 'proxima_execucao' => '2026-01-01T00:00:00Z'], '10');

        $this->assertSame('<xml />', $download['content']);
        $this->assertSame('application/xml', $download['mime_type']);
        $this->assertSame('nfce.xml', $download['filename']);
        $this->assertSame('pdf-binary', $pdf['content']);
        $this->assertSame('cGRmLWJpbmFyeQ==', $pdf['base64']);
        $this->assertSame('application/pdf', $pdf['mime_type']);
        $this->assertSame('nfce.pdf', $pdf['filename']);
        $this->assertSame(['status' => 'blocked'], $readiness);
        $this->assertSame([['id' => 'cfop-1']], $cfops);
        $this->assertSame(['id' => 'schedule-1'], $schedule);
        $this->assertSame('/api/v1/integrations/company/10/documents/erp-1/xml', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/api/v1/integrations/company/10/documents/erp-1/pdf', $history[1]['request']->getUri()->getPath());
        $this->assertSame('/api/v1/integrations/company/10/readiness', $history[2]['request']->getUri()->getPath());
        $this->assertSame('/api/v1/integrations/company/10/fiscal/cfops', $history[3]['request']->getUri()->getPath());
        $this->assertSame('/api/v1/integrations/company/10/schedules', $history[4]['request']->getUri()->getPath());
    }

    public function test_v1_ibpt_helpers_use_company_scoped_fiscal_utils_paths(): void
    {
        $history = [];
        $client = $this->client([
            new Response(200, [], json_encode(['data' => ['valores' => ['tributo_total' => 12.34]]])),
            new Response(200, [], json_encode(['data' => ['totais' => ['tributo_total' => 45.67]]])),
        ], $history);

        $item = $client->consultIbptItem('10', [
            'uf' => 'SP',
            'ncm' => '84715010',
            'value' => 100,
            'description' => 'Produto',
            'origin_code' => '0',
        ]);
        $coupon = $client->consultIbptCoupon('10', [
            'uf' => 'SP',
            'items' => [
                ['ncm' => '84715010', 'value' => 100],
            ],
        ]);

        $this->assertSame(['tributo_total' => 12.34], $item['valores']);
        $this->assertSame(['tributo_total' => 45.67], $coupon['totais']);
        $this->assertSame('/api/v1/integrations/company/10/fiscal/utils/ibpt', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/api/v1/integrations/company/10/fiscal/utils/ibpt/coupon', $history[1]['request']->getUri()->getPath());
        $this->assertStringContainsString('"value":100', (string) $history[0]['request']->getBody());
        $this->assertStringContainsString('"items"', (string) $history[1]['request']->getBody());
    }

    public function test_inbound_nfe_company_first_aliases_use_expected_paths(): void
    {
        $history = [];
        $client = $this->client([
            new Response(200, [], json_encode(['data' => ['document' => ['id' => 'doc-1']], 'ok' => true, 'error' => null])),
            new Response(200, [], json_encode(['data' => ['xml' => '<nfe />'], 'ok' => true, 'error' => null])),
            new Response(200, [], json_encode(['data' => ['id' => 'doc-1'], 'ok' => true, 'error' => null])),
            new Response(200, [], json_encode(['data' => ['id' => 'doc-1'], 'ok' => true, 'error' => null])),
        ], $history);

        $manifest = $client->manifestCompanyInboundNfe('10', '22', ['event_type' => 'ciencia']);
        $download = $client->downloadCompanyInboundNfeXml('10', '22');
        $updated = $client->updateCompanyInboundNfeEntryBookkeeping('10', '22', ['cfop' => '1102']);
        $confirmed = $client->confirmCompanyInboundNfeEntryBookkeeping('10', '22');

        $this->assertTrue((bool) ($manifest['ok'] ?? false));
        $this->assertTrue((bool) ($download['ok'] ?? false));
        $this->assertTrue((bool) ($updated['ok'] ?? false));
        $this->assertTrue((bool) ($confirmed['ok'] ?? false));
        $this->assertSame('/api/v1/integrations/company/10/inbound/nfe/22/manifest', $history[0]['request']->getUri()->getPath());
        $this->assertSame('/api/v1/integrations/company/10/inbound/nfe/22/download-xml', $history[1]['request']->getUri()->getPath());
        $this->assertSame('/api/v1/integrations/company/10/inbound/nfe/22/entry-bookkeeping', $history[2]['request']->getUri()->getPath());
        $this->assertSame('/api/v1/integrations/company/10/inbound/nfe/22/entry-bookkeeping/confirm', $history[3]['request']->getUri()->getPath());
    }

    public function test_webhook_signature_helper_matches_hmac_contract(): void
    {
        $this->assertSame(
            hash_hmac('sha256', 'delivery-1.2026-01-01T00:00:00Z.{"ok":true}', 'whsec_test'),
            NotaAgilClient::webhookSignature('whsec_test', 'delivery-1', '2026-01-01T00:00:00Z', '{"ok":true}')
        );
    }

    public function test_nfse_nacional_canonical_contract_accepts_only_expected_paths(): void
    {
        NfseNacionalCanonicalContract::assertCanonical([
            'id' => 'nfse-1',
            'tpAmb' => '2',
            'prestador' => [
                'cnpj' => '12345678000199',
                'enviarIM' => true,
                'opSimpNac' => '1',
            ],
            'tomador' => [
                'documento' => '12345678909',
                'endereco' => [
                    'logradouro' => 'Rua Exemplo',
                ],
            ],
            'servico' => [
                'cTribMun' => '0107',
                'descricao' => 'Servico de teste',
            ],
            'valor_servicos' => 100,
        ]);

        $this->expectException(NfseNacionalContractException::class);

        try {
            NfseNacionalCanonicalContract::assertCanonical([
                'prestador' => [
                    'cnpj' => '12345678000199',
                    'codigo_atividade' => '123',
                ],
                'servico' => [
                    'codigo_servico_municipal' => '0107',
                ],
            ]);
        } catch (NfseNacionalContractException $exception) {
            $this->assertSame(
                ['prestador.codigo_atividade', 'servico.codigo_servico_municipal'],
                $exception->invalidFields
            );
            $this->assertContains('servico.cTribMun', $exception->expectedFields);
            $this->assertNotContains('prestador.omitirIM', $exception->expectedFields);

            throw $exception;
        }
    }

    public function test_nfse_nacional_canonical_contract_rejects_omitir_im(): void
    {
        $this->expectException(NfseNacionalContractException::class);

        try {
            NfseNacionalCanonicalContract::assertCanonical([
                'prestador' => [
                    'cnpj' => '12345678000199',
                    'inscricaoMunicipal' => '000000000033061',
                    'omitirIM' => false,
                ],
                'servico' => [
                    'cTribMun' => '0107',
                ],
            ]);
        } catch (NfseNacionalContractException $exception) {
            $this->assertSame(['prestador.omitirIM'], $exception->invalidFields);
            $this->assertNotContains('prestador.omitirIM', $exception->expectedFields);

            throw $exception;
        }
    }

    public function test_nfse_nacional_provider_policy_is_canonicalized(): void
    {
        $policy = NfseNacionalCanonicalContract::canonicalizeProviderPolicy([
            'required_fields' => ['servico.cNBS', 'service.activity_code'],
            'visible_fields' => ['servico.cTribNac', 'service.cnae_code'],
            'field_schema' => [
                'servico.cNBS' => ['label' => 'NBS customizado'],
                'service.national_tax_code' => ['label' => 'Codigo nacional legado'],
            ],
        ]);

        $this->assertSame(['servico.cNBS'], $policy['required_fields']);
        $this->assertSame(['servico.cTribNac'], $policy['visible_fields']);
        $this->assertSame('NBS customizado', $policy['field_schema']['servico.cNBS']['label']);
        $this->assertSame(['servico.cTribNac'], $policy['field_schema']['servico.cTribNac']['payload_paths']);
        $this->assertArrayNotHasKey('service.national_tax_code', $policy['field_schema']);
        $this->assertArrayNotHasKey('servico.codigo_atividade', $policy['field_schema']);
        $this->assertArrayNotHasKey('servico.codigoCnae', $policy['field_schema']);
    }

    public function test_stored_inbound_and_fiscal_registration_use_distinct_api_routes(): void
    {
        $page = ['dados' => [['id' => '1']], 'meta' => ['pagina_atual' => 2]];
        $history = [];
        $client = $this->client([
            new Response(200, [], json_encode($page)),
            new Response(200, [], json_encode(['dados' => ['consultado' => true]])),
            new Response(200, [], json_encode(['dados' => ['alterado' => true]])),
            new Response(422, [], json_encode(['codigo' => 'emitente_incompleto', 'erros' => ['inscricao_estadual' => ['Obrigatória']]])),
        ], $history);

        $this->assertSame($page, $client->listStoredInboundNfeV2(['pagina' => 2]));
        $this->assertSame(['consultado' => true], $client->lookupTaxpayerRegistryV2(['uf' => 'PA', 'cnpj' => '00000000000100']));
        $fields = ['inscricao_estadual' => '000012345'];
        $this->assertSame(['alterado' => true], $client->syncCompanyFiscalRegistrationV2('00000000000100', $fields));
        try {
            $client->syncCompanyFiscalRegistrationV2('00000000000100', $fields);
            $this->fail('Esperava uma exceção de validação HTTP 422');
        } catch (NotaAgilApiException $error) {
            $this->assertSame(422, $error->statusCode);
            $this->assertSame('emitente_incompleto', $error->payload['codigo']);
            $this->assertSame(['inscricao_estadual' => ['Obrigatória']], $error->errors);
        }

        $this->assertCount(4, $history);
        $requests = array_column($history, 'request');
        $this->assertSame('GET', $requests[0]->getMethod());
        $this->assertStringEndsWith('/nfe/entrada?pagina=2', (string) $requests[0]->getUri());
        $this->assertSame('GET', $requests[1]->getMethod());
        $this->assertStringEndsWith('/fiscal/utilitarios/cadastro-contribuinte?uf=PA&cnpj=00000000000100', (string) $requests[1]->getUri());
        $this->assertSame('PUT', $requests[2]->getMethod());
        $this->assertStringEndsWith('/configuracao/cadastro-fiscal', $requests[2]->getUri()->getPath());
        $this->assertSame(['cnpj_esperado' => '00000000000100', 'dados' => $fields], json_decode((string) $requests[2]->getBody(), true));
    }

    private function client(array $responses, array &$history): NotaAgilClient
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        return new NotaAgilClient(
            'https://api.test/api/v1/integrations',
            'test-token',
            new Client(['handler' => $stack]),
        );
    }
}
