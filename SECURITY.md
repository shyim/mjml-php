# Security Policy

## Supported Versions

Security fixes are released for the latest version only.

## Reporting a Vulnerability

Please do not open a public issue. Use
[Report a vulnerability](https://github.com/shyim/mjml-php/security/advisories/new)
on the Security tab instead. Only the maintainers can read your report.

Please include the MJML that causes the problem, the options you use, and the
version of this package and of PHP.

## Scope

MJML markup is trusted input, as described under
[Security in the README](README.md#security). Unescaped HTML in a template that
an attacker can write is therefore not a vulnerability. These are:

- a way around the URL scheme allowlist
- reading files outside the allowed `mj-include` directories
- network access while rendering
- markup that makes rendering take excessive time or memory
