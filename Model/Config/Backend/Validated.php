<?php

declare(strict_types=1);

namespace NoncePay\Payment\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;
use NoncePay\Payment\Core\Settings;

/**
 * Refuses a wallet, coin list, logo URL, tolerance or API base URL that the payment links would reject.
 */
class Validated extends Value
{
    /**
     * @inheritdoc
     */
    public function beforeSave()
    {
        $field = (string) $this->getData('field');
        $errors = Settings::fromParams([
            $field => (string) $this->getValue(),
            'test_mode' => (string) $this->getFieldsetDataValue('test_mode'),
        ])->errors;
        if (isset($errors[$field])) {
            // phpcs:ignore Magento2.Translation.ConstantUsage -- the messages are the literals of Core\Settings.
            throw new LocalizedException(__('NoncePay: %1', __($errors[$field])));
        }
        return parent::beforeSave();
    }
}
