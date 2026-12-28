=== MEG Careers – Job Listings & Applications ===
Contributors: megventure
Tags: jobs, careers, job listing, recruitment, application form
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publish job openings, take applications with a CV upload and delete them on time.

== Description ==

A careers page for your own site, with or without WooCommerce. Applications stay in your dashboard. The plugin contacts no outside service.

**Jobs**

* A "Jobs" post type with department, location, employment type, work arrangement, country code and last day to apply.
* A job closes by itself after its last day, or when you tick "Closed". A closed job leaves the list, its form and its search engine data are removed and its page asks search engines not to index it.
* A "Job openings" block and the shortcode `[megv_careers]`, with filters for department, location, employment type and work arrangement. Shortcode attributes: `department` (slug), `per_page`, `filters="no"`.
* schema.org JobPosting data on open jobs, built only from what you entered. No salary is ever added. It is left out when a job has no location (or, for remote jobs, no country code) or no description.

**Applications**

* Fields: full name, e-mail address, phone (optional), cover letter (optional), CV and a consent box.
* Open applications without a job through `[megv_careers_apply]` (switched off by default).
* A list in the dashboard with search, status (New, Reviewing, Interview, Offer, Hired, Rejected), internal notes and bulk actions.
* An e-mail to you about each application (no CV and no cover letter in it) and a confirmation to the applicant. Both can be switched off. With WooCommerce active they use its e-mail design.

**CV files**

* PDF, DOC and DOCX only, up to 10 MB (default 5 MB). The extension, the file signature and the detected type have to agree.
* Files with visible scripts, macros or embedded files are refused. This is a basic check, **not a virus scan**: open downloaded files with the same care as e-mail attachments.
* Files are encrypted before they are written to the uploads folder, under random names in a folder with a random name. They are downloaded from the dashboard by users who may manage applications (administrators by default).
* Apache and LiteSpeed: the folder carries an `.htaccess` file that refuses every request, as long as the server reads such files (`AllowOverride`) (tested on Apache; LiteSpeed reads the same file, not tested).
* nginx ignores `.htaccess`, so someone who knew the exact address would receive the encrypted bytes. To refuse those requests too, add this to the server block: `location ~* /megv-careers-[a-f0-9]+/ { deny all; }`

**No age, gender, photo or marital status fields**

The form deliberately does not ask for a date of birth, gender, photo, marital status, nationality or religion. Such details are not needed to decide whom to interview, they invite discrimination (also unintended), in many countries asking for them is unlawful or risky, and data you do not collect cannot leak. A CV may still contain them; consider saying in the job description that they are not wanted.

**Spam protection**

There is no CAPTCHA. Instead:

* a hidden trap field;
* a signed time stamp: a form sent within 3 seconds or more than a day after it was shown is not accepted;
* 5 applications a day per signed-in account, or per browser cookie for guests;
* a ceiling for all guests together: 60 an hour and 300 a day. A warning appears above the application list when it was reached;
* at most 3 confirmation e-mails a day to one address. Later applications are still stored and announced to you;
* the same application sent twice is stored once.

Nothing typed into the form and no IP address is used to refuse an application, so nobody can shut out an applicant by using their e-mail address, also behind a CDN. The limit of this approach: a program that drops cookies is stopped only by the ceiling for all guests, and while it is full other guests cannot apply. If you are attacked, add protection in front of the site (your host or CDN). The filters `megv_jb_limit_per_browser`, `megv_jb_limit_site_hour`, `megv_jb_limit_site_day`, `megv_jb_limit_mail_per_email` and `megv_jb_min_fill_seconds` change the numbers.

== Privacy ==

* Stored: name, e-mail address, phone, cover letter, CV, the consent text and time, status and your notes.
* Applications and CV files are deleted permanently after the retention period (default 180 days, at most 1095). The task runs through WP-Cron, which needs visits to the site or a real cron job.
* Tools → Export Personal Data and Erase Personal Data include applications (by e-mail address), with their CV files: the export archive has a folder `job-application-files`, and erasing deletes the files. WordPress keeps export archives in the uploads folder under a random name and removes them after a few days.
* A cookie (`megv_jb_client`, one day) is set only when a guest sends the form. No IP address is read or stored; counters and a hashed fingerprint of what was sent are kept for up to one day.
* E-mails and your backups hold copies outside the retention period.
* **On a public demo site, stop outgoing e-mail** (for example `add_filter( 'megv_jb_send_mail', '__return_false' );`) and tell visitors not to enter real data.

You remain responsible for your privacy notice and legal basis. Set the consent text in the settings.

== Installation ==

1. Install and activate the plugin.
2. Go to Jobs → Add job.
3. Add the "Job openings" block to a page, for example "Careers".
4. Check Jobs → Settings.

== Frequently Asked Questions ==

= Do I need WooCommerce? =

No.

= Who can read applications? =

Users with the `manage_options` capability (administrators). The filter `megv_jb_manage_capability` changes that. Editors can write jobs but cannot see applications.

= The job page gives "page not found". =

Save Settings → Permalinks once. Job pages live under `/jobs/`; the filter `megv_jb_job_slug` changes it. Do not give a page of your own the same address as a job.

= Can the CV folder be outside the web root? =

Yes, with the filter `megv_jb_cv_directory`.

= I moved the site and CV files do not open. =

The encryption key is kept in the database (option `megv_jb_key`). If the value is damaged, new CVs are refused until it is restored from a backup. Move the database and the uploads folder together. Deleting that option makes stored CVs unreadable. Encryption protects the files against direct web access, not against someone who has both the database and the files.

= I use a page cache. =

The server always checks whether a job is still open. A cached page may show the form until the cache expires. If visitors see "The page was open for too long", keep job pages cached for less than 12 hours.

= What happens when I delete the plugin? =

Data is kept unless "Delete jobs, applications, CV files and settings" is ticked. While the plugin is inactive or deleted, **nothing is deleted on schedule**.

== Changelog ==

= 1.0.1 =
* The drop-down lists and long labels in the "Job details" box of the job editor now stay inside the box.

= 1.0.0 =
* First release.
