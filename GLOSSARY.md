# Meexo

Meexo is a CMS for building websites. These are the terms we use for its parts and for the websites built with it.

## Language

**Meexo template**:
The project that every new site starts from.
_Avoid_: Host, skeleton, base project

**Site**:
One deployed project created from the Meexo template. After it's created, it's independent of the template.
_Avoid_: App, instance, installation

**Neonbug package**:
A reusable feature, such as news or galleries, that is released on its own and shared by many sites.
_Avoid_: Plugin, module

**App package**:
A feature that belongs to a single site and is never shared with others.
_Avoid_: Local package, custom module

**Admin list**:
The page in the admin area that lists all items of one package.
_Avoid_: List view

**Export**:
A spreadsheet file with all items of one admin list, in all languages of the site.
_Avoid_: Download, report

**Slug**:
The part of an item's address that an editor chooses, usually based on its title. An item has its own slug in each language. Anything before it in the address, such as the language or date, isn't part of the slug.
_Avoid_: Url, path

**Version**:
The complete content of an item as it was saved at one point: all languages, along with fields that languages share. Versions are numbered for each item separately and never change.
_Avoid_: Revision, history entry

**Live version**:
The version of an item that the public website uses. An item has one at most. Whether visitors can see the item also depends on its other settings, such as whether it's published.
_Avoid_: Published version, active version, current version

**Draft**:
A version that was saved without making it live, and hasn't been live since.
_Avoid_: Unpublished version

**Content link**:
A link to an item's page on the public website, in one language. An item has one for each language in which its slug is set.
_Avoid_: Public link, link

**Manual order**:
The order of items that an editor sets by dragging them.
_Avoid_: Ordering
