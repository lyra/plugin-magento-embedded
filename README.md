# Sogecommerce for Magento 2

Sogecommerce for Magento 2 is an open source plugin that links e-commerce websites based on Magento to Sogecommerce secure payment gateway developed by [Lyra Network](https://www.lyra.com/).

## Installation & upgrade

- Require the plugin with composer

```
composer require lyranetwork/plugin-magento-embedded dev-sogecommerce
```
- Enable module

```
php bin/magento module:enable --clear-static-content Lyranetwork_SogecommerceEmbedded
```
- Upgrade database

```
php bin/magento setup:upgrade
```
- Re-run compile command

```
php bin/magento setup:di:compile
```
- Update static files

```
php bin/magento setup:static-content:deploy [locale]
```
- In order to deactivate the module

```
php bin/magento module:disable --clear-static-content Lyranetwork_SogecommerceEmbedded
```

## Configuration

- In Magento 2 administration interface, browse to  __STORES > Configuration__  menu.
- Go to  __SALES__  section and clic on the link  __Payment Methods__  .
- Expand Sogecommerce Embedded payment method and click on  __Configure the payment form__  button to enter your gateway credentials.
- Click Magento  __Save__  button to register configuration to database.
- Refresh invalidated Magento cache after config saved.

## License

Each Sogecommerce payment module source file included in this distribution is licensed under the Open Software License (OSL 3.0).

Please see LICENSE.txt for the full text of the OSL 3.0 license. It is also available through the world-wide-web at this URL: https://opensource.org/licenses/osl-3.0.php.