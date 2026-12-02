=== Slugstay ===
Contributors: 5ivecanons
Tags: replace media, media library, pdf, qr code, downloads
Tested up to: 7.1
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Swap the file behind a link without changing the link. Printed QR codes, sent emails, and saved bookmarks keep working.

== Description ==

= Swap the file. The link stays. =

The dinner menu changed on Friday. The QR codes have been on every table since Tuesday. With SlugStay, you upload the new menu, point the existing link at it, and the next guest who scans gets tonight's menu. Nobody reprints anything, and nobody needs to know there was a scramble in the kitchen.

SlugStay gives a file its own address on your domain, like yoursite.com/menus/dinner.pdf, and lets you choose which upload lives behind it. When a new edition is ready, select it and save. The address stays put, so every link you've already handed out keeps pointing to the right thing.

= Where it earns its keep =

* **Menus, price sheets, and event programs.** Print the QR code once, then update the PDF as often as the details change.
* **Quarterly and annual reports.** Give shareholders one link to bookmark. Each quarter, point it at the newest report, and even last quarter's email opens the current one.
* **Files that belong at the root of your domain.** Publish ads.txt and similar files from the WordPress admin, with no FTP login or developer favor required.
* **Site migrations.** Recreate the file paths from your old site so links that have been circulating for years still land somewhere useful.

= How it works =

Each SlugStay entry pairs a public path with a source file from your uploads. Visitors see a clean address on your domain instead of a long /wp-content/uploads/ path with a date in it. Switching files doesn't overwrite anything. The previous version stays in your Media Library, so rolling back is as simple as selecting it again.

WordPress blocks some file types from being uploaded by default. If you need one of them, such as JSON, you can allow it on the Slugstay settings screen.

= Powered by 5ivecanons =

We're 5ivecanons, a creative agency based in Jacksonville, Florida. We built SlugStay for our own clients, who needed control over where their files live on the web and a way to update them without reprinting anything. We figured they weren't the only ones. Learn more about us at [5ivecanons.com](https://5ivecanons.com/).

== Installation ==

1. In your WordPress admin, go to Plugins > Add New Plugin, search for SlugStay, then install and activate it.
2. Go to Slugstay and click Add New Static File.
3. Give the entry a title and a public path, such as menus/dinner.pdf, without a leading slash.
4. Click Select / Upload to choose the source file, then publish the entry.
5. Click Copy public URL and use the address in your QR code, email, or website.

== Frequently Asked Questions ==

= How do I change the file behind a link? =

Open the entry under Slugstay, click Select / Upload, choose the new file, and update the entry. Leave the public path as it is, and every existing link will open the new file.

= What happens to the old file? =

Nothing. It stays in your Media Library. SlugStay only changes which file the link points to, so you can switch back at any time by selecting the old one again.

= Can I keep file paths from my old website? =

Yes, as long as the new site is on the same domain. Create an entry using the old path, choose the matching file from your uploads, and links that went out years ago keep working.

= Can I publish ads.txt at the root of my domain? =

Yes. Enter ads.txt as the public path and SlugStay serves it at yoursite.com/ads.txt. If a physical ads.txt file already sits on your server, your web server will usually answer with that one first, so remove it once your SlugStay entry is live.

= Why am I still seeing the old file? =

It's almost always a cache. If your site uses a caching plugin or a CDN, clear it after switching files. Browsers hang on to files too, so check in a private window before assuming anything is broken.

= Which file types can I use? =

Anything WordPress already lets you upload. To allow more, such as JSON, open the Slugstay settings screen and select the types you need.

= Why is the slug wearing sunglasses? =

His link isn't going anywhere. He's very relaxed about it.

== Screenshots ==

1. Give a file a public path on your domain and choose its source from your uploads.
2. Every entry lists its public URL beside the file it currently serves, with one-click copy.
3. Allow additional upload types on the Slugstay settings screen.

== Changelog ==

= 1.0.5 =

* Bump the release version so it does not overlap versions already published for this plugin.

= 1.0.1 =

* Use the slugstay text domain and prefix so the plugin can be translated and does not collide with other plugins.

= 1.0.0 =

* Initial release.
