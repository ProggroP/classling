# Translating Kurswerkstatt

Every text you see in Kurswerkstatt lives in this folder, one JSON file per language.
English (`en.json`) is the source: every other language falls back to English for any
text it does not have yet, so a half-finished translation never breaks a page.

You need no PHP knowledge to translate. Changes reach the server through a pull request.

## Fix or improve a text

1. Open the language file on GitHub, e.g. `lang/de.json`, and click the pencil icon.
2. Change the text after the colon. Keep the key on the left as it is.
3. Choose **Create a new branch … and start a pull request** and describe the change.

## Add a language

1. Copy `en.json` to `<code>.json`. Use the code layerling uses for the language
   (`fr`, `nl`, `pt-br`, `zh-cn`, … see the list below), so that participants also get
   layerling itself in that language.
2. Set `"_language"` to the language's own name (`"Français"`, `"Nederlands"`), delete
   `"_note"`, and translate the texts. You can leave texts out and add them later.
3. Open a pull request. The language shows up in the language menu as soon as the file is
   on the server; no code change is needed.

Languages layerling knows: `en ms cs da de es fr it hu nl nb pl pt-pt pt-br ro sl fi sv tr ru he ar th ko ja zh-cn zh-tw`.
Another code works for Kurswerkstatt, but layerling then stays in its own language.

## Rules for texts

- **Placeholders** in curly braces, such as `{name}` or `{n}`, are filled in by the app.
  Keep each one exactly as written (you may move it within the sentence). The check fails
  if a translation has a different set of placeholders than `en.json`.
- `**bold**` marks bold text. HTML is not allowed: it is shown as typed.
- Numbers are written as `Participants: {n}` rather than `{n} participants`, so no plural
  forms are needed. Keep it that way if your language would otherwise need them.
- `time.format` is a [PHP date format](https://www.php.net/manual/en/datetime.format.php),
  e.g. `d.m.Y H:i` (German) or `Y-m-d H:i`.
- Use the same words as layerling's own translation for things the user sees there,
  such as the “Server” tab and the “Students” folder.
- Texts address participants directly and informally (German: *du*).

## Check before you send

```sh
php tools/i18n-check.php
```

It lists missing translations (warnings) and real problems (errors: broken JSON, wrong
placeholders, unknown keys). The same check runs automatically on every pull request.

## For developers

In PHP, `t('key', ['name' => $x])` returns the text and `th(...)` the same, escaped for HTML.
A new text needs a key in `en.json` (the check fails otherwise); add the German text to
`de.json` as well. Keys are grouped by page: `login.*`, `teacher.*`, `class.*`, …
