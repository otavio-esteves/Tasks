<?php

namespace App\Domain\Categories;

use App\Domain\Categories\Exceptions\InvalidCategoryChecklist;

final class DefaultChecklists
{
    public const MAX_ITEMS = 100;

    public const MAX_LABEL_LENGTH = 255;

    public const BY_SLUG = [
        'inexigibilidade' => [
            'DFD',
            'ETP',
            'Matriz de riscos',
            'Declaração de viabilidade',
            'Termo de Referência',
            'Pesquisa de preços e comprovantes',
            'Relatório de levantamento de preços',
            'Justificativa de preço',
            'Autorização para abertura do procedimento',
            'Declaração de adequação orçamentária e financeira',
            'Notificação do fiscal de contrato',
            'Termo de autuação',
            'Justificativa da contratação direta e razão da escolha',
            'Minuta do contrato',
            'Checklist de conformidade processual',
            'Despacho de encaminhamento ao jurídico',
            'Termo de atendimento às ressalvas jurídicas',
            'Termo de autorização da contratação',
            'Ato de contratação direta para publicação',
            'Certidão de publicação da inexigibilidade',
            'Contrato administrativo',
            'Extrato do contrato',
            'Certidão de publicação do contrato',
            'Certidão de publicação do empenho',
        ],
        'dispensa-de-licitacao' => [
            'Documento de Formalização de Demanda (DFD)',
            'Estudo Técnico Preliminar (ETP)',
            'Matriz de riscos',
            'Declaração de viabilidade',
            'Termo de Referência (TR)',
            'Pesquisa de preços e comprovantes',
            'Relatório de levantamento de preços',
            'Justificativa de preço',
            'Solicitação de orçamento',
            'Modelo de proposta comercial',
            'Demonstrativo de observância do limite legal e não fracionamento',
            'Aviso de dispensa de licitação',
            'Justificativa da não publicação prévia do aviso (quando cabível)',
            'Autorização para abertura do procedimento',
            'Declaração de adequação orçamentária e financeira',
            'Notificação do fiscal de contrato',
            'Termo de autuação',
            'Justificativa da contratação direta e razão da escolha do fornecedor',
            'Minuta do contrato',
            'Justificativa para substituição do contrato (quando cabível)',
            'Checklist de conformidade processual',
            'Despacho de encaminhamento ao jurídico',
            'Termo de atendimento às ressalvas jurídicas',
            'Termo de autorização da contratação',
            'Ato de contratação direta para publicação',
            'Certidão de publicação da dispensa',
            'Contrato administrativo',
            'Extrato do contrato',
            'Certidão de publicação do contrato',
            'Certidão de publicação do empenho',
            'Despacho de encaminhamento ao Controle Interno',
        ],
        'registro-de-precos' => [
            'DFD individualizado por secretaria ou unidade',
            'Consolidação das demandas',
            'ETP',
            'Matriz de riscos',
            'Declaração de viabilidade da contratação',
            'Termo de Referência',
            'Pesquisa de preços e comprovantes',
            'Relatório de levantamento de preços',
            'Planilha consolidada de itens e valores',
            'Justificativa de preço',
            'Aviso de Intenção de Registro de Preços',
            'Termo de encerramento ou justificativa de não realização da IRP',
            'Autorização para abertura do procedimento licitatório',
            'Declaração de adequação orçamentária e financeira',
            'Notificação do fiscal de contrato',
            'Termo de autuação',
            'Edital de pregão eletrônico',
            'Modelo de proposta comercial',
            'Modelos de declarações',
            'Minuta da Ata de Registro de Preços',
            'Minuta do contrato administrativo',
            'Checklist de conformidade processual',
            'Despacho de encaminhamento ao jurídico',
            'Termo de atendimento às ressalvas jurídicas',
            'Aviso de licitação',
            'Certidão de publicação do edital',
            'Minutas de respostas a esclarecimentos e impugnações',
            'Aviso de retificação ou republicação',
            'Relatório de julgamento',
            'Minuta de decisão sobre recursos',
            'Termo de adjudicação',
            'Termo de homologação',
            'Ata de Registro de Preços',
            'Extrato da Ata de Registro de Preços',
            'Certidão de publicação da ata',
            'Contrato administrativo',
            'Extrato do contrato',
            'Certidão de publicação do contrato',
            'Certidão de publicação do empenho',
            'Despacho de encaminhamento ao Controle Interno',
        ],
    ];

    /** @return list<string> */
    public static function fromText(string $text): array
    {
        $lines = preg_split('/\R/u', $text) ?: [];

        return array_values(array_filter(array_map('trim', $lines), fn (string $label) => $label !== ''));
    }

    /**
     * @param  list<string>  $original
     * @param  list<string>  $current
     * @param  list<string>  $submitted
     */
    public static function ensureUnchanged(array $original, array $current, array $submitted): void
    {
        if ($current !== $original && $current !== $submitted) {
            throw new InvalidCategoryChecklist('Outra edição alterou o checklist. Reabra a categoria para conferir a versão atual.');
        }
    }

    /** @param list<string> $labels */
    public static function validate(array $labels): void
    {
        if (count($labels) > self::MAX_ITEMS) {
            throw new InvalidCategoryChecklist('O checklist pode ter até 100 etapas.');
        }

        foreach ($labels as $index => $label) {
            if (trim($label) === '' || mb_strlen($label) > self::MAX_LABEL_LENGTH) {
                $position = $index + 1;
                throw new InvalidCategoryChecklist("A etapa {$position} deve ter entre 1 e 255 caracteres.");
            }
        }
    }
}
