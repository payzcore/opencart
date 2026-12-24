# PayzCore OpenCart extension v1.0.2

For OpenCart 3.0.x. OpenCart 4.x is not supported.

## Fixed
- **Payment page was not shown:** the payment page template was in a folder that the OpenCart 3 storefront does not read, so customers were sent back to checkout after confirming the order. It is now in `catalog/view/theme/default/template/`.
- **Extension Installer:** the old folder is also outside the paths that the OpenCart 3 installer allows, so installing the ZIP from the admin panel failed. The release file is now named `payzcore-opencart.ocmod.zip`, as the installer requires.
- **Wrong amount with several currencies:** the order total was converted from the currency the customer browsed in instead of the store's base currency. It is now always base currency to USD. The payment method is hidden when the store has no USD exchange rate.
- **Status on the payment page:** the status address contained `&amp;`, so the page never noticed a completed payment.
- **Late or repeated webhooks:** an expired or cancelled event of an earlier attempt can no longer change an order that is paid, has a newer payment, or was moved to another status by the store. A repeated webhook no longer sends a second customer email. A second paid attempt is added as an order comment.
- Opening the confirm page again after payment no longer sets the order back to pending.

## Updating
Upload the new files, then delete the old folder `catalog/view/template/` if it only contains `extension/payment/payzcore*.twig`. No settings change.

Docs: https://docs.payzcore.com/integrations/opencart
