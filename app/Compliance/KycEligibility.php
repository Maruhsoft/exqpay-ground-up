<?php
declare(strict_types=1);

namespace Exqpay\Compliance;

use PDO;
use RuntimeException;

final class KycEligibility
{
    private const LEVELS = ['none' => 0, 'basic' => 1, 'standard' => 2, 'enhanced' => 3];

    public function __construct(
        private PDO $db,
        private bool $required = true,
        private string $minimumLevel = 'standard'
    ) {
        if (!isset(self::LEVELS[$minimumLevel])) {
            throw new RuntimeException('Invalid minimum KYC level configuration.');
        }
    }

    public function assertCustomerEligible(int $customerId, string $action): void
    {
        if (!$this->required) {
            return;
        }
        if ($customerId < 1 || trim($action) === '') {
            throw new RuntimeException('A valid customer and action are required.');
        }

        $query = $this->db->prepare('SELECT status, kyc_status, kyc_level FROM customers WHERE id=:id LIMIT 1');
        $query->execute(['id' => $customerId]);
        $customer = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($customer) || $customer['status'] !== 'active') {
            throw new RuntimeException('Customer account is not eligible.');
        }
        if ($customer['kyc_status'] !== 'approved'
            || !isset(self::LEVELS[$customer['kyc_level']])
            || self::LEVELS[$customer['kyc_level']] < self::LEVELS[$this->minimumLevel]) {
            throw new KycRequiredException('Complete the required identity verification before continuing.');
        }
    }
}

final class KycRequiredException extends RuntimeException {}
