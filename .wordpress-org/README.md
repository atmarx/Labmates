# The WordPress.org listing's pictures

These go in the plugin's Subversion repository under `assets/`, not in the plugin itself.  WordPress.org shows them on the listing: the banner across the top, the icon in search results, and the screenshots in the order `readme.txt` captions them.

- `banner-1544x500.jpg`, `banner-772x250.jpg`: the banner, at two sizes.
- `icon-256x256.png`, `icon-128x128.png`: the icon.
- `screenshot-1.png` to `screenshot-4.png`: made by `node bin/store-shots.js` from the development site.

Everyone pictured is invented.  The portraits are linocut-style prints drawn by an image model from a written description of each invented person, kept in `bin/portraits/` so `bin/seed.php` can give the development site the same lab every time.  They are prints on purpose: nobody should mistake one for a photograph of a real person.
