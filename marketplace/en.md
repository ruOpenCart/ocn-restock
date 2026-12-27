# OCN: Back in Stock

## Short description

Email customers when a product or a specific option is back in stock.

## Description

A shopper enters an email address for an unavailable item or option. They follow the link in the email and confirm the request within 48 hours. Once stock is replenished, the store sends one notification.

Check outgoing mail and enable the extension for the selected store. Configure the OpenCart scheduler on the server. The ocn_restock task checks up to 50 confirmed requests per store each hour. The form appears automatically without a layout assignment.

**Requirements** — OpenCart 4.1.0.4 (minimum and tested version), PHP 8.1 or later.

[User guide (Russian)](https://opencart.name/projects/ai-simple/modules/restock) · [GitHub](https://github.com/ruOpenCart/ocn-restock)

## Before installation

A legacy theme uninstaller can delete the request table during migration. Back up subscriptions and test delivery with a dedicated email address.

Keep an independent backup of the store files and database. Test on a staging store first. Before making changes to a live store, confirm that you have tested them and understand the consequences.

You use this software at your own risk. The author accepts no liability whatsoever.
