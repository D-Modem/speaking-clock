# FreePBX

The FreePBX module must have `app_speakingclock` and the voices in
Asterisk. The text to speech engines must have `dmodem-tts`. Thus, install
these three parts together.

## Install with make

Do these steps on the FreePBX machine, from the top of the repository:

```sh
make
sudo make install asterisk tts freepbx
```

The build includes the FreePBX module if `fwconsole` or
`/etc/freepbx.conf` is on the machine. If the build does not find
FreePBX, add `PBX="asterisk freepbx"` to the two commands.

`make install freepbx` does these steps:

1. It copies `freepbx/speakingclock` into the modules directory of FreePBX
   (`/var/www/html/admin/modules`, or `AMPWEBROOT/admin/modules` from
   `/etc/amportal.conf`).
2. It runs `fwconsole chown`, `fwconsole ma install speakingclock` and
   `fwconsole reload`.

Install `tts` before `freepbx`, because the module adds the text to speech
engines that it finds when it installs. `sudo make install` (all parts)
installs the parts in the correct sequence.

These settings change the install:

- `FREEPBX_DIR=/path/admin/modules`: a different modules directory.
- `FWCONSOLE=no`: copy the module, but do not run `fwconsole`. The install
  also does not run `fwconsole` when you set `DESTDIR`.

## Install with Module Admin

`make freepbx` makes `build/freepbx/speakingclock-<version>.tgz`. In
FreePBX, go to **Admin > Module Admin > Upload Modules** and upload this
file. Then install the module.

You must also install `app_speakingclock` and the voices, as
[Asterisk](asterisk.md) tells, and `dmodem-tts` (`sudo make install tts`).

## Use

**Applications > Speaking Clock** lists your clocks. Each clock is a
destination for inbound routes, IVRs and time conditions. Each clock can
also have a number that extensions can dial.

Each row of the list has two icons. The pencil icon opens the clock. The
trash icon deletes the clock, after you confirm. If a route or another
object uses the clock as its destination, the module does not delete the
clock. Change that destination first.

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
