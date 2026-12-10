# Puzzle Path coupon QR update

The two patches update the existing WordPress plugin and the separate
Koko landing page. They do not change coupon records, tables, options,
or checkout pricing code.

## Apply to copies of the current production files

1. Back up the installed PuzzlePath Booking plugin and the landing page
   files. Copy the contents of plugin-files into the active plugin folder.
   Apply plugin-main.patch with that folder as the working directory.
   The patch contains two integration points.
   If the live main file differs from the development copy, merge the
   two integration points into the live copy. Keep the plugin active
   throughout deployment so its existing activation hook does not run.
2. For landingpage.patch, use a working folder with public/index.php
   from /home/ozbizfin/puzzlepath.com.au/landingpage and private/src/
   from /home/ozbizfin/puzzlepath-landing-private. Apply the patch to
   the copies, then deploy the four updated files to their original
   public and private locations. Use git apply --check before git apply
   from the corresponding working folder. Preserve the production
   entrypoint's existing hosting config include and flags.
3. In WordPress, open PuzzlePath Booking > Coupons. Expand Coupon QR
   code on an existing active coupon and select Generate QR code.
   Download the SVG and scan it. Confirm the landing page shows the
   stored coupon code and percentage, then select a quest and confirm
   the discount at checkout before payment. Check the existing brochure
   campaign and a direct visit as well. Do not submit a live payment
   during verification.

The lookup endpoint is read-only and returns only an available coupon's
code and percentage. It checks global usage and expiry. Checkout still
checks customer-specific eligibility. Keep the landing response and
/wp-json/puzzlepath/v1/landing-coupon uncached so usage and expiry stay
current. Existing printed campaign links remain supported.

## Fixed-dollar QR vouchers

Apply the WordPress update containing the fixed-dollar lookup. Apply
`fixed-dollar-landingpage.patch` on top of the earlier landing-page QR
update from a working directory containing `public/index.php` and `src/`.
Keep the installed hosting bootstrap and configuration in place.

The landing page accepts either a whole percentage or an integer AUD cent
amount and passes the coupon code to checkout. The QR URL format is unchanged.
Verify a fixed voucher, a percentage voucher and an expired voucher without
submitting a live payment.
