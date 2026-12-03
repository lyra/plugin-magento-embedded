<?php
/**
 * Copyright © Lyra Network.
 * This file is part of Sogecommerce plugin for Magento 2. See COPYING.md for license details.
 *
 * @author    Lyra Network (https://www.lyra.com/)
 * @copyright Lyra Network
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 */

namespace Lyranetwork\SogecommerceEmbedded\Helper;

use Lyranetwork\SogecommerceEmbedded\Model\Api\Form\Api as SogecommerceApi;

class Rest extends \Magento\Framework\App\Helper\AbstractHelper
{
    public static $abandonedStatuses = [
        'ABANDONED',
        'EXPIRED'
    ];

    /**
     * @var Lyranetwork\SogecommerceEmbedded\Helper\Data
     */
    private $dataHelper;

    /**
     * @param \Lyranetwork\SogecommerceEmbedded\Helper\Data $dataHelper
     */
    public function __construct(
        \Lyranetwork\SogecommerceEmbedded\Helper\Data $dataHelper
    ) {
        $this->dataHelper = $dataHelper;
    }

    /**
     * Extract the first (or only) transaction from the payment gateway answer.
     *
     * @param array<string, mixed> $answer Decoded payment gateway answer
     *
     * @return array<string, mixed> The first transaction data
     */
    public static function getTransaction(array $answer): array
    {
        $transaction = isset($answer['transactions']) ? $answer['transactions'][0] : $answer;

        return self::getTransactionData($transaction);
    }

    /**
     * Check that the payment response data contains all required Sogecommerce hash fields.
     *
     * @param array<string, mixed> $data Raw POST data from the payment gateway
     *
     * @return bool True when kr-hash, kr-hash-algorithm and kr-answer keys are all present
     */
    public function checkResponseFormat(array $data): bool
    {
        return isset($data['kr-hash']) && isset($data['kr-hash-algorithm']) && isset($data['kr-answer']);
    }

    /**
     * Verify the HMAC signature of a payment gateway response.
     *
     * Computes a SHA-256 HMAC over the kr-answer value using the provided key
     * and compares it with the kr-hash field supplied by the gateway.
     *
     * @param array<string, mixed> $data Raw POST data from the payment gateway
     * @param string               $key  HMAC secret key (return/SHA key)
     *
     * @return bool True when the computed hash matches the gateway-supplied hash
     */
    public function checkResponseHash(array $data, string $key): bool
    {
        $supportedSignAlgos = array('sha256_hmac');

        if (trim($key) === '') {
            $this->dataHelper->log('Missing signature key for response hash validation.', \Psr\Log\LogLevel::ERROR);

            return false;
        }

        // Check if the hash algorithm is supported.
        if (! in_array($data['kr-hash-algorithm'], $supportedSignAlgos)) {
            $this->dataHelper->log('Hash algorithm is not supported: ' . $data['kr-hash-algorithm'], \Psr\Log\LogLevel::ERROR);

            return false;
        }

        // On some servers, / can be escaped.
        $krAnswer = str_replace('\/', '/', $data['kr-answer'] ? $data['kr-answer'] : '');

        $hash = hash_hmac('sha256', $krAnswer, $key);

        // Return true if calculated hash and sent hash are the same.
        return hash_equals($hash, (string) $data['kr-hash']);
    }

    /**
     * Safely retrieve a value from an array by key.
     *
     * @param array<string, mixed>|null $answer Source array
     * @param string                    $key    Key to look up
     *
     * @return mixed The value at $key, or null if absent
     */
    public function getProperty(?array $answer, string $key)
    {
        return $answer[$key] ?? null;
    }

    /**
     * Build a normalised payment result array from a payment gateway answer.
     *
     * For multi-payment sequences, card brand is set to 'MULTI', the full
     * transaction sequence is JSON-encoded into paymentSequence, and the
     * total order amount is used as the amount.
     *
     * @param array<string, mixed> $answer Decoded payment gateway answer
     *
     * @return array<string, mixed> Normalised payment result data
     */
    public static function getPaymentResult(array $answer): array
    {
        $result = self::getTransaction($answer);

        if (self::isMultiPayment($answer)) {
            $transactions = $answer['transactions'];
            $paymentSeq = [
                'transactions' => []
            ];

            foreach ($transactions as $trs) {
                $paymentSeq['transactions'][] = self::getTransactionData($trs);
            }

            $result['cardBrand'] = 'MULTI';
            $result['paymentSequence'] = json_encode($paymentSeq);
            $result['amount'] = $answer['orderDetails']['orderTotalAmount'];
        }

        return $result;
    }

    /**
     * Determine whether a payment result represents a fully cancelled payment.
     *
     * For multi-payment sequences every instalment must have a cancelled status.
     * For single payments the status is checked directly against the cancelled statuses list.
     *
     * @param array<string, mixed> $paymentResult Normalised payment result (from {@see self::getPaymentResult()})
     *
     * @return bool True when the payment (or all its instalments) is cancelled
     */
    public static function isCancelledPayment(array $paymentResult): bool
    {
        if (isset($paymentResult['cardBrand']) && $paymentResult['cardBrand'] === 'MULTI') {
            $sequences = json_decode($paymentResult['paymentSequence'], true);
            foreach ($sequences['transactions'] as $transaction) {
                if (! SogecommerceApi::isCancelledPayment($transaction['status'])) {
                    return false;
                }
            }

            return true;
        } else {
            return in_array($paymentResult['status'], SogecommerceApi::getCancelledStatuses(), true);
        }
    }

    /**
     * Check whether a payment status represents an abandoned or expired payment.
     *
     * @param string $status Gateway order or transaction status.
     * @return bool
     */
    public static function isAbandonedPayment(string $status): bool
    {
        return in_array($status, self::$abandonedStatuses);
    }

    /**
     * Extract and normalize the relevant fields from a raw transaction object.
     *
     * @param array<string, mixed> $transaction Raw transaction data from the gateway answer
     *
     * @return array<string, mixed> Flat normalised transaction data
     */
    private static function getTransactionData(array $transaction): array
    {
        $result = [
            'uuid' => $transaction['uuid'] ?? '',
            'status' => $transaction['detailedStatus'] ?? '',
            'amount' => $transaction['amount'] ?? '',
            'currency' => $transaction['currency'] ?? '',
            'operationType' => $transaction['operationType'] ?? '',
            'errorCode' => $transaction['errorCode'] ?? '00',
            'detailedErrorCode' => $transaction['detailedErrorCode'] ?? '',
            'errorMessage' => $transaction['errorMessage'] ?? ''
        ];

        if (isset($transaction['transactionDetails'])) {
            $transactionDetails = $transaction['transactionDetails'];
            $cardDetails = $transactionDetails['cardDetails'];

            $result['effectiveAmount'] = $transactionDetails['effectiveAmount'] ?? '';
            $result['effectiveCurrency'] = $transactionDetails['effectiveCurrency'] ?? '';
            $result['changeRate'] = $transactionDetails['changeRate'] ?? '';
            $result['sequenceNumber'] = $transactionDetails['sequenceNumber'] ?? '1';
            $result['liabilityShift'] = $transactionDetails['liabilityShift'] ?? '';
            $result['riskControl'] = $transactionDetails['fraudManagement']['riskControl'] ?? '';
            $result['riskAssessments'] = $transactionDetails['fraudManagement']['riskAssessments']['results'] ?? '';
            $result['transId'] = $cardDetails['legacyTransId'] ?? '';
            $result['cardBrand'] = $cardDetails['effectiveBrand'] ?? '';
            $result['cardNumber'] = $cardDetails['pan'] ?? '';
            $result['expiryMonth'] = $cardDetails['expiryMonth'] ?? '';
            $result['expiryYear'] = $cardDetails['expiryYear'] ?? '';
            $result['cardHolder'] = $cardDetails['cardHolderName'] ?? '';
            $result['authorizationResult'] = $cardDetails['authorizationResult'] ?? '';
            $result['installmentNumber'] = $cardDetails['installmentNumber'] ?? '';
            $result['authenticationStatus'] = $cardDetails['authenticationResponse']['value']['status'] ?? '';
            $result['authenticationType'] = $cardDetails['authenticationResponse']['value']['authenticationType'] ?? '';
            $result['cavv'] = $cardDetails['threeDSResponse']['authenticationResultData']['cavv'] ?? '';
            $result['expectedCaptureDate'] = $cardDetails['expectedCaptureDate'] ?? '';

            if (isset($transactionDetails['wallet'])) {
                $result['wallet'] = $transactionDetails['wallet'];
            }
        }

        return $result;
    }

    /**
     * Return the risk control results as an associative array.
     * Each entry maps a control name to its result value (OK, WARNING, or ERROR).
     *
     * @param array<string, mixed> $transaction Raw transaction data from the gateway answer
     *
     * @return array<string, string> Risk control results keyed by control name
     */
    public function getRiskControl(array $transaction): array
    {
        $riskControl = $this->getProperty($transaction, 'riskControl');
        if (! $riskControl) {
            return [];
        }

        $riskControlFormatted = '';
        foreach ($riskControl as $value) {
            if (! isset($value['name']) || ! isset($value['result'])) {
                continue;
            }

            $riskControlFormatted .= "{$value['name']}={$value['result']};";
        }

        if (! isset($riskControlFormatted) || ! trim($riskControlFormatted)) {
            return [];
        }

        // Get a URL-like string.
        $riskControlFormatted = str_replace(';', '&', $riskControlFormatted);

        $result = [];
        parse_str($riskControlFormatted, $result);

        return $result;
    }

    /**
     * Return the risk assessment results as a list of result codes.
     *
     * Possible values include INFORM, WARNING, and ERROR.
     *
     * @param array<string, mixed> $transaction Raw transaction data from the gateway answer
     *
     * @return string[] List of risk assessment result codes
     */
    public function getRiskAssessment(array $transaction): array
    {
        $riskAssessment = $this->getProperty($transaction, 'riskAssessments');
        if (! isset($riskAssessment) || ! trim($riskAssessment)) {
            return [];
        }

        return explode(';', $riskAssessment);
    }

    /**
     * Return a formatted error message for a transaction.
     *
     * When the transaction carries an errorCode, the gateway error message is
     * returned with the code appended in parentheses. Otherwise falls back to
     * the translated result message.
     *
     * @param array<string, mixed> $transaction Raw transaction data from the gateway answer
     *
     * @return string|null Formatted error message, or null when no error
     */
    public function getErrorMessage(array $transaction): ?string
    {
        $code = $this->getProperty($transaction, 'errorCode');
        if ($code) {
            return ucfirst($this->getProperty($transaction, 'errorMessage')) . ' (' . $code . ').';
        }

        return '';
    }

    /**
     * Determine whether a payment is a fractionned payment.
     *
     * @param array<string, mixed> $answer Decoded payment gateway answer
     *
     * @return bool True when the answer is a multi-payment sequence, false otherwise
     */
    private static function isMultiPayment(array $answer): bool
    {
        if (! isset($answer['transactions']) || count($answer['transactions']) <= 1) {
            return false;
        }

        $transaction = $answer['transactions'][0];

        return isset($transaction['transactionDetails']['cardDetails']['sequenceType'])
            && $transaction['transactionDetails']['cardDetails']['sequenceType'] === 'MULTI_PAYMENT_MEAN';
    }
}