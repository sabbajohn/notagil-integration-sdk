# Changelog

Todas as mudancas relevantes deste projeto serao documentadas aqui.

O formato segue [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) e as versoes seguem [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.6.1] - 2026-12-05

### Fixed
- Preserva a confirmação atômica das credenciais geradas pelo ERP no
  provisionamento de parceiros, já utilizada pelo ERP e pelo Balansys.

## [0.6.0] - 2026-12-05

### Added
- Leitura das NF-e já sincronizadas, sem uma nova consulta à SEFAZ.
- Consulta de inscrição estadual e sincronização do cadastro fiscal na API v2.

## [0.5.0] - 2026-10-21

### Added
- PHP: cliente separado para provisionamento/ativação de contas parceiras, DTOs,
  IDs string, classificação segura de falhas e Retry-After.
- Ponte opcional Laravel12, desabilitada por padrão, com adapters explícitos,
  migrations preservadoras, outbox cifrada, fila pós-commit, fencing, limite,
  retry/replay e conciliação manual sem backfill.
- Testes HTTP mockados e integração Laravel com SQLite em memória/fila falsa.

### Fixed
- Isolamento/uniqueness da outbox independente da collation do banco, com digests
  de identidade canônicos e verificação byte a byte dos valores originais.
- Leituras de controle da outbox e limite sempre no primário, sem depender de
  sticky ou de replicação após uma escrita.

## [0.4.6] - 2026-08-21

### Added
- Inutilizacao idempotente de numeracao NF-e/NFC-e v2 nos clientes PHP e TypeScript.
- Campos canonicos `codigo_status` e `motivo_status` e estados `bloqueado` e `denegado` nas respostas de documento.

### Changed
- OpenAPI e normalizadores sincronizados com consulta remota explicita e acoes de consulta/inutilizacao.

## [0.4.5] - 2026-08-14

### Added
- Correcao e reenvio auditavel de NF-e/NFC-e v2 com `correctAndResendDocumentV2`, `Idempotency-Key`, replay e dados da tentativa de emissao.
- Helpers PHP e TypeScript para parametrizacao/CNC/diagnostico e distribuicao da NFS-e Nacional, IBPT de servico, operacoes fiscais e formulas tributarias.

### Changed
- Emissao por operacao v2 alinhada ao contrato publico em portugues: `tipo_documento`, `metadados`, `retrato.itens`, `produto_id`, `quantidade`, `valor_unitario` e `valor_bruto`.
- OpenAPI v2 e tipos TypeScript gerados sincronizados com a superficie atual do servico, rejeitando aliases publicos em ingles como `items`, `counterparty`, `document_data`, `product_id`, `quantity` e `unit_price`.
- OpenAPI v2 e tipos gerados sincronizados com as 19 operacoes publicas adicionadas desde a ultima atualizacao do SDK.

## [0.4.1] - 2026-06-28

### Changed
- README raiz expandido com fluxo completo de integracao, escolha entre v1/v2, autenticacao, idempotencia, emissao por operacao, emissao direta, NFSe Nacional, IBPT, webhooks, tratamento de erros e checklist de producao.
- Exemplos de NFSe Nacional documentam `servico.cNBS` com 9 digitos sem pontuacao e reforcam que `prestador.omitirIM` nao deve ser enviado.
- Contrato canonico PHP de NFSe Nacional passa a rejeitar explicitamente `prestador.omitirIM`, alinhado ao contrato TypeScript e a regra de nao omitir a inscricao municipal.

## [0.4.0] - 2026-06-23

### Added
- Suporte explicito a integracao v2 nos SDKs PHP e TypeScript, com factories `v2`, defaults para `/api/v2/integrations`, unwrap de envelope `dados` e leitura versionada de docs publicas.
- Metodos v2 companyless para contratos fiscais, emissao direta, emissao por operacao, documentos, configuracao, certificados, catalogos fiscais, produtos, tomadores, webhooks, metricas e cobranca.
- Contrato v2 evoluido de produtos nos SDKs e OpenAPI, com `cod_sku`, `codigo_operacional`, `produto_tipo`, `tipo_item`, `natureza_item`, `origem_mercadoria`, `servico_codigo`, `cod_classe_tributo`, `fiscal_tags` e `fiscal_base`.
- CRUD v2 do catalogo auxiliar de produtos para unidades, conversoes, classificacoes, familias, codigos de barras, apresentacoes, precos, fornecedores, locais/endereco de estoque, lotes e saldos.
- Metodos IBPT v1/v2 para consulta de item e cupom: `consultIbptItem`, `consultIbptCoupon`, `consultIbptItemV2` e `consultIbptCouponV2`.
- Contrato `FiscalCanonicalPayloadV2` no TypeScript e helper PHP `FiscalCanonicalV2Contract`, com validacao local de campos publicos em portugues e builders por `document_type`.
- OpenAPI v2 em `openapi/integration-v2.yaml` e tipos gerados em `typescript/src/openapi-types-v2.ts`.

### Changed
- `normalizeDocumentResponse` agora entende respostas v2 em portugues (`tipo_documento`, `status_fiscal`, `chave_documento`, `artefatos`) alem dos blocos legados.
- Erros v2 com `mensagem`, `codigo` e `erros` passam a preencher as excecoes tipadas dos SDKs.

## [0.3.0] - 2026-06-08

### Added
- Metodos de descoberta de documentacao publica nos SDKs PHP e TypeScript, incluindo `openapi_url` e `swagger_url`.
- Helpers `normalizeDocumentResponse` nos SDKs para promover campos canônicos a partir de `legacy_aliases` sem espalhar fallback manual nos clientes.
- Tipos TypeScript para `legacy_aliases` e `response_contract`, alinhados ao contrato OpenAPI publico atual.

### Changed
- OpenAPI sincronizado com a superficie atual da API de integracao, incluindo bloco explicito de compatibilidade em respostas.
- Documentacao, exemplos e homologacao dos SDKs agora apontam para `https://api_notagil.sabbasistemas.com.br/api/v1/integrations`.
- Frontends e consumidores recomendados passam a priorizar `document_type`, `series`, `number`, `access_key`, `protocol` e `authorized_at`.

## [0.2.0] - 2026-05-26

### Added
- Contrato canonico de NFSe Nacional exposto nos SDKs PHP e TypeScript, com validacao local dos campos aceitos e normalizacao da `form_policy`.

### Changed
- OpenAPI e tipos gerados agora documentam o payload PT-BR de emissao direta de NFSe Nacional.
- `provider-info` de NFSe passa a expor apenas campos canônicos públicos como `servico.cTribMun`, `servico.cTribNac`, `servico.cNBS`, `servico.codigoCnae`, `servico.codigo_atividade`, `servico.benefit_code`, `prestador.opSimpNac` e `prestador.mei`.
- O helper de policy do SDK mantém mapeamento de aliases antigos apenas como compatibilidade de leitura, mas a saída pública é exclusivamente canônica.

## [0.1.1] - 2026-05-23

### Changed
- Contrato de emissao por `operation_code` padronizado em `snapshot.counterparty` e `snapshot.document_data`.
- Tipos TypeScript marcam `snapshot.customer`, `snapshot.complementary`, `snapshot.totals`, `snapshot.tax_totals` e aliases legados de item como proibidos.
- Documentacao deixa claro que `buyer_identified` e informativo e que a identificacao fiscal depende de documento/CPF/CNPJ presente.

## [0.1.0-beta.5] - 2026-05-21

### Added
- Smoke tests do SDK TypeScript executados sobre o build publicado em `dist/`.

### Changed
- Tratamento de erro do SDK TypeScript endurecido para respostas nao-JSON, preservando `NotagilApiError` com `body.raw`.
- Helper de assinatura de webhook TypeScript agora falha com mensagem explicita quando a Web Crypto API nao estiver disponivel.

## [0.1.0-beta.4] - 2026-05-21

### Added
- Metodos PHP e TypeScript para perfis fiscais de emissor e atribuicoes de perfil por empresa.
- Aliases company-first para manifestacao, download XML e escrituracao da superficie de entrada NF-e.

### Changed
- Contrato OpenAPI sincronizado com a versao atual publicada pela API publica de integracao.
- Tipos TypeScript regenerados a partir do contrato novo, incluindo responses tipados para documentos, certificados, takers e NF-e de entrada.

### Notes
- Breaking beta: os aliases sem `companyId` e os fluxos de emissao por `payload` legado foram removidos. Use sempre metodos company-scoped e o envelope `snapshot`.

## [0.1.0-beta.3] - 2026-05-20

### Added
- Documentacao da estrutura padronizada do payload de emissao fiscal por `operation_code` e `snapshot`.

### Changed
- OpenAPI de integracao revisado para a superficie de emissao por `operation_code`.

## [0.1.0-beta.2] - 2026-05-20

### Added
- Metodos PHP e TypeScript para preview e emissao de documentos por `operation_code` usando o envelope `snapshot`.
- Schemas OpenAPI para `OperationDocumentRequest` e rotas `/documents/{operation_code}` com e sem empresa explicita.

## [0.1.0-beta.1] - 2026-05-18

### Added
- Clientes PHP e TypeScript para gerenciar perfis de operacao, referencias de aliquota e conjuntos de regras fiscais por empresa.
- Metodos TypeScript para empresas, documentos company-scoped, produtos, tomadores, webhooks, metricas e billing.
- Suporte a requisicoes `DELETE` no cliente TypeScript.
- Contrato OpenAPI e tipos gerados atualizados para a superficie fiscal e operacoes completas de webhooks.

### Changed
- Documentacao de instalacao atualizada para `0.1.0-beta.1`.

## [0.1.0-beta.0] - 2026-05-18

### Added
- Primeiro release publico beta do SDK de integracao NotaAgil.
- Pacote PHP `notagil/integration-sdk` com cliente agnostico de framework baseado em Guzzle.
- Pacote TypeScript `@notagil/integration-sdk` com cliente ESM e tipos para os principais contratos de integracao.
- Suporte a preview, criacao, listagem, consulta, cancelamento e correcao de documentos fiscais.
- Suporte a envio direto de payload fiscal e transmissao direta de XML NFe/NFCe.
- Endpoints auxiliares para empresas, configuracao fiscal, produtos, tomadores, webhooks, metricas e billing.
- Contrato OpenAPI versionado em `openapi/integration-v1.yaml`.
- Fluxo de release para publicar TypeScript no npm e PHP no Packagist a partir de tags semver.

### Notes
- Este release e beta: a API publica v1 deve preservar compatibilidade, mas os SDKs ainda podem receber ajustes ergonomicos antes de `1.0.0`.
