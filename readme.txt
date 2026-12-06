=== BRZones Address Autocomplete ===
Contributors: brzones
Tags: postcode, address autocomplete, checkout, zip code, woocommerce
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fills in the state and city at WooCommerce checkout as soon as the buyer types a postcode.

== Description ==

BRZones Address Autocomplete saves buyers typing and cuts address mistakes: after the buyer picks a country and types a postcode, the state (or province) and the city are filled in.

Website: [BRZones](https://www.brzones.com) · [Setup guide](https://www.brzones.com/integrations#woocommerce-address) · [Try it online](https://www.brzones.com/Docs)

* Works on the Checkout block, the classic checkout (shortcode) and the My account address forms, for billing and shipping addresses.
* When several places share a postcode (Australia's 2000 covers Sydney, Haymarket, The Rocks and more), the most likely city is filled in and the city box lists the others to pick from.
* Moves the postcode up, before the city and state (on the classic checkout right after the country), so the state and city are already filled in when the buyer gets to them. You can switch this off.
* Never overwrites a city the buyer typed. The state follows the postcode.
* If a postcode is not found or BRZones cannot be reached, nothing changes: buyers type the state and city themselves and checkout works as usual.
* Each postcode is looked up once a day at most: answers are kept on your site.
* Compatible with High-Performance Order Storage (HPOS).
* Free: lookups do not count toward any BRZones plan.

Postcode data covers Australia, the United States, the United Kingdom, Canada, New Zealand and many more countries.

== External services ==

This plugin connects to [BRZones](https://www.brzones.com), which holds the postcode data. Without it the plugin cannot fill in addresses.

What is sent, and when:

* When a buyer types a postcode at checkout or in My account (and the answer is not already saved on your site): the country code and the postcode, plus a short one-way hash of the buyer's IP address made with your site's secret salt, which BRZones uses only to stop one visitor from making too many lookups. The buyer's IP address itself, name, e-mail, street address, phone number and payment data are never sent. The buyer's browser only talks to your own site; your site asks BRZones.
* When you open WooCommerce > BRZones Address, connect, disconnect or press "Look up": your store key and the request needed for that action. Connecting sends your site address and site name to BRZones.
* Every request carries your store key ID, a timestamp and a signature, and a User-Agent with the plugin version and your site address.

BRZones counts lookups per store and day (number of lookups and how many were found). It does not keep the postcodes, addresses or IP addresses.

* [Terms of Service](https://www.brzones.com/Terms)
* [Privacy Policy](https://www.brzones.com/Privacy)

== Installation ==

1. Upload the plugin (Plugins > Add New > Upload Plugin) and activate it. WooCommerce must be active.
2. Go to WooCommerce > BRZones Address and press "Connect BRZones account". Sign in to BRZones (or create a free account) and press "Connect store"; you come back to WordPress connected.
   Or make a store key at [brzones.com/woocommerce/connect](https://www.brzones.com/woocommerce/connect?product=address) and paste it under "Enter a key by hand".
3. Try a postcode on the same page, then open your checkout and type one.

== Frequently Asked Questions ==

= Does it cost anything? =

No. A free BRZones account is enough, and lookups do not count toward any BRZones plan.

= Can I use it with BRZones Shipping Rates? =

Yes. Each plugin connects with its own store key, so connecting one does not disconnect the other.

= What if my theme or checkout has no state field for a country? =

Then only the city is filled in. For the United Kingdom, for example, WooCommerce asks for an optional county, which the plugin leaves alone.

= What happens when BRZones is down? =

Nothing changes on the checkout: buyers type the state and city themselves. After a failed call the plugin does not ask BRZones again for one minute.

== Screenshots ==

1. WooCommerce > BRZones Address: the connected BRZones account, the try box and the settings.
2. Checkout block: the buyer typed the postcode 2000 and the suburb and state were filled in, with a note that 9 places share this postcode.
3. Classic checkout: the ZIP code comes right after the country; the city and state are filled in from it.
4. The try box with the raw answer: the state and every place that shares the postcode.

== Changelog ==

= 1.0.1 =
* Settings page: the try box fills in the state and city as you type a postcode (country list, example postcodes, the places that share a postcode, the raw answer), the same way checkout does.

= 1.0.0 =
* First release: postcode to state and city on the Checkout block, the classic checkout and My account addresses; postcode moved before the city and state; connect by redirect or by key; city list when several places share a postcode; answers kept for a day.
