<?php

declare(strict_types=1);

namespace Antevemus\ASpecificationBr;

/**
 * SensitiveDocument - A Brazilian document BrSensitiveDataPolicy can keep out of a change record.
 *
 * The personal ones (`BrSensitiveDataPolicy::PERSONAL`) identify a natural person: CPF, CNH, PIS/PASEP,
 * voter registration number, RENAVAM, PIX key and phone number. CNPJ, CEP and vehicle plate are public or
 * identify a company or a place; they are hidden only when asked for.
 *
 * @version    1.2.0
 * @package    Antevemus\ASpecificationBr
 * @author     Heliton Junior (CTO) - <contato@antevemus.com.br>
 * @copyright  Copyright (c) 2026 Antevemus Soluções Inovadoras em TI Ltda.
 * @license    MIT
 */
enum SensitiveDocument: string
{
    case Cpf = 'cpf';
    case Cnh = 'cnh';
    case Pis = 'pis';
    case VoterId = 'voterId';
    case Renavam = 'renavam';
    case PixKey = 'pixKey';
    case Phone = 'phone';
    case Cnpj = 'cnpj';
    case Cep = 'cep';
    case VehiclePlate = 'vehiclePlate';
}
