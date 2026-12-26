# Struktur Folder DENOVA

## Struktur Repository Framework

```text
denova/
├── core/
│   ├── Application.php
│   ├── Config.php
│   ├── ErrorHandler.php
│   ├── HttpException.php
│   ├── Logger.php
│   ├── ModuleManager.php
│   ├── Request.php
│   ├── Response.php
│   ├── Router.php
│   └── View.php
├── modules/
│   ├── api/
│   ├── authentication/
│   ├── cache/
│   ├── database/
│   ├── email/
│   ├── middleware/
│   ├── notification/
│   ├── session/
│   ├── ui/
│   ├── upload/
│   └── validation/
├── cli/
│   └── denova
├── tests/
│   ├── Assert.php
│   ├── run.php
│   ├── api_test.php
│   ├── core/
│   └── modules/
├── docs/
├── examples/
│   ├── basic/
│   └── rest-api/
├── .github/
│   ├── ISSUE_TEMPLATE/
│   ├── PULL_REQUEST_TEMPLATE.md
│   └── workflows/ci.yml
├── denova.php
├── composer.json
├── README.md
├── LICENSE
├── CONTRIBUTING.md
├── CODE_OF_CONDUCT.md
├── SECURITY.md
└── CHANGELOG.md
```

## Struktur Proyek Pengguna (hasil `denova create`)

```text
website-saya/
├── index.php
├── pages/
│   ├── layout.php
│   └── home.php
├── components/
├── modules/
└── storage/
```
