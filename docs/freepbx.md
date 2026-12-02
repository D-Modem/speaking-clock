# FreePBX

Do one of these procedures:

- Put `freepbx/speakingclock` into a tarball and install it with Module
  Admin (upload).
- Copy `freepbx/speakingclock` to `/var/www/html/admin/modules/` and run
  `fwconsole ma install speakingclock`.

The module must have app_speakingclock, installed as [Asterisk](asterisk.md) tells.
Then **Applications > Speaking Clock** lists your clocks. Each clock is a
destination for inbound routes, IVRs and time conditions. Each clock can
also have a number that extensions can dial.

## Text to speech engines

`sudo make install` (or only `sudo make install tts`) installs `dmodem-tts` in `/usr/local/bin`. It also
installs one link to `dmodem-tts` for each voice of our synthesisers:

- `dmodem-tts-mssam-<voice>`: `sam`, `mike`, `mary`, `mike-tel` and
  `mary-tel`.
- `dmodem-tts-macintalk-<voice>`: the 25 MacInTalk and PlainTalk voices
  (for example, `fred`, `zarvox` and `victoria-hq`).

The name of the link gives the synthesiser and the voice. `dmodem-tts`
accepts the options of flite, pico2wave, text2wave and swift. Thus, each
link can replace one of these engines. It writes a WAV file at 22050 Hz
(8000 Hz for `mike-tel` and `mary-tel`).

```
dmodem-tts-mssam-mike -f text.txt -o out.wav
dmodem-tts-macintalk-zarvox -o out.wav "Hello, caller."
```

When you install the module, it adds one engine to **Settings > Text To
Speech Engines** for each link in `/usr/local/bin` and `/usr/bin`. The
name of the engine is `dmodem-<synthesiser>-<voice>` (for example,
`dmodem-mssam-mike`). The module does not change an engine that has the
same name and a different path. When you uninstall the module, it removes
its engines.

If you install the synthesisers or the Text To Speech Engines module after
this module, install this module again to add the engines:

```
fwconsole ma install speakingclock
```

**Caution:** The `propolys-tts.agi` script of the Text to Speech module
runs only the engines that have the names `text2wave`, `flite`, `swift`,
`pico` or `polly`. It does not run an engine that has a different name.
Thus, a Text to Speech destination that uses a `dmodem-*` engine is
silent. To use one of our voices with the stock script, add an engine with
one of these names and the path of a link. For example, the name `flite`
and the path `/usr/local/bin/dmodem-tts-mssam-mike`.
