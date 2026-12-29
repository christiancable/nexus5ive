# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

A small, closed circle of a few dozen regulars who know each other. Most are old friends from the UCLAN CompSoc BBS of the mid-90s. Registration is usually closed. A typical visit: drop in, catch up on what's new (Latest, and Next to jump to the next unread topic), read, and post or chat.

A few of them are admins and section or topic moderators. They look after sections, topics, moderation reports and the BBS's modes, alongside using the BBS as members.

## Product Purpose

Nexus is a bulletin board system (BBS): the community's long-running home for conversation. Its web version has run since 2001, and it carries on the spirit of the UCLAN CompSoc BBS. Success means the regulars keep coming back, can quickly see what's new since they last looked, and the place keeps its in-joke character.

## Positioning

It's "the old-school style in-joke of a BBS": a private place for one particular group, with decades of shared history and the conventions that came with it. It doesn't try to be a general forum, a social network or a product for strangers.

## Operating Context

- **Structure:** hierarchical sections, which hold topics; topics hold posts. Members also have profile comments, chat (direct messages), @mentions and notifications, and Who is Online.
- **Reading flow:** read state per topic drives Latest and Next.
- **Modes:** seasonal modes (for example Xmas, Halloween) set the login page welcome and a theme, and can replace members' own themes. Admins switch modes by hand.
- **Themes:** Bootstrap 5 themes (Default, Excelsior, Halloween, Hotdog, Nexus2, Xmas). Members pick their own unless a mode replaces it.
- **Archive mode:** a read-only mode for preserving history, including content imported from the original Nexus 2 BBS.

## Capabilities and Constraints

- **Stack:** Laravel, Livewire, Bootstrap 5.3 and Vite (see CLAUDE.md). Every screen has to work under every theme, so styling goes through Bootstrap variables and components rather than hard-coded colours.
- **Terminology:** section, topic, post, comment (on a profile), chat, mode, theme, moderator, sysop/admin.

## Brand Commitments

- The name **Nexus** and the Nexus logo. The ASCII-art Nexus 5 banner lives in the readme.
- **Heritage is a wink, not a costume.** Everyday screens stay a clean, modern Bootstrap app. The retro BBS flavour comes through in names, copy, the logo, and optional themes and modes such as Nexus2.
- The voice is playful and in-jokey with old friends (the default welcome text, for example). It's never corporate.

## Evidence on Hand

- **Real content:** the production BBS at nexus5.org.uk, with decades of member posts, and the Nexus 2 legacy data under `untracked/`.
- **Absences:** there are no testimonials, metrics or marketing claims, and none should be invented.

## Product Principles

1. **What's new comes first.** Getting a returning member to unread posts quickly matters more than anything else on a screen.
2. **It's for people who already belong.** Optimise for the regulars, not for impressing strangers.
3. **The character lives in the details.** Keep the in-joke tone in copy and themes, and keep the interface itself clear.
4. **Every theme is a first-class citizen.** A screen isn't finished until it works in all of them.

## Accessibility & Inclusion

- **Phones matter.** Many visits are on mobile, and screens must work well at phone widths. A bottom navigation bar appears below the `lg` breakpoint.
- **Themes must stay readable.** Every theme and mode, novelty ones included, must keep readable text contrast.
