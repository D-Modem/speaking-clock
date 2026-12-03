# Building and installing

CMake builds this repository (`CMakeLists.txt`). The `Makefile` only
calls CMake. Use these commands from the top of the repository:

```sh
make                 # modules for the PBXs found here, mssam, macintalk,
                     # sclock-render, and the Microsoft and Apple voice data
sudo make install    # modules, configs, voices/ into each PBX's sounds/speaking-clock,
                     # and the synthesisers with their voice data under /usr/local
make test            # render 30 seconds of Pat Simmons with sclock-render
```

The build directory is `build`. You must have CMake 3.16 or later, a C
compiler and Python 3.

## Parts

To build one part, give its target. To install one part, give its
component after `install`:

| Target | Component | Items |
|---|---|---|
| `asterisk` | `asterisk` | `app_speakingclock.so`, `speakingclock.conf` (only if there is no file), `voices/` into `sounds/speaking-clock` |
| `freeswitch` | `freeswitch` | `mod_speakingclock.so`, `autoload_configs/speakingclock.conf.xml` (only if there is no file), `voices/` into `sounds/speaking-clock` |
| `mssam` | `mssam` | `mssam`, and its voice data |
| `macintalk` | `macintalk` | `macintalk`, and its voice data |
| `freepbx` | `freepbx` | The target makes `build/freepbx/speakingclock-<version>.tgz` for Module Admin. The component installs `freepbx/speakingclock` into the modules directory of FreePBX, then runs `fwconsole` ([freepbx.md](freepbx.md)) |
| `tts` | `tts` | `dmodem-tts`, and one link for each live voice ([freepbx.md](freepbx.md)). The target builds `mssam` and `macintalk` |
| `core` | (none) | `build/core/sclock-render` |

For example: `make asterisk`, then `sudo make install asterisk`.
`make components` shows the components. `make targets` shows all targets.

Other targets:

- `make voices-mssam`, `make voices-macintalk`: download the voice data.
- `make test-mssam`, `make test-macintalk`: speak a sentence with each
  voice, into `build/`.
- `make clean-voices`: remove the downloaded voice data (`sources/`).
- `make clean`: remove what the build made. `make distclean`: remove
  `build/`.

## Settings

The build makes `app_speakingclock` if the headers of Asterisk are
installed. It makes `mod_speakingclock` if the headers of FreeSWITCH are
installed. It includes the FreePBX module if `fwconsole` or
`/etc/freepbx.conf` is on the machine. These settings change the build:

| Setting of `make` | CMake option | Effect |
|---|---|---|
| `PBX="asterisk freeswitch freepbx"` | `SC_PBX` | Selects the modules. `PBX=none` builds no module. |
| `ASTERISK_INCLUDE=` | `ASTERISK_INCLUDE` | The headers of Asterisk, if they are not in `/usr/include`. |
| `FS_INCLUDE=` | `FS_INCLUDE` | The headers of FreeSWITCH, if `pkg-config freeswitch` does not find them. |
| `MODULES_DIR=`, `CONF_DIR=`, `SOUNDS_DIR=` | `ASTERISK_*_DIR`, `FREESWITCH_*_DIR` | The directories of the PBX. The default comes from `pkg-config`, else from the directories of the distribution. |
| `FREEPBX_DIR=` | `FREEPBX_MODULES_DIR` | The modules directory of FreePBX. The default is `AMPWEBROOT/admin/modules` from `/etc/amportal.conf`, else `/var/www/html/admin/modules`. |
| `FWCONSOLE=no` | `SC_FWCONSOLE=OFF` | `make install freepbx` copies the module, but does not run `fwconsole`. With `DESTDIR`, the install also does not run `fwconsole`. |
| `FETCH=no` | `SC_FETCH=OFF` | Does not download the voice data. The install then installs the synthesisers only. |
| `SYNTH=no` | `SC_SYNTH=OFF` | Does not build `mssam`, `macintalk` and `dmodem-tts`. |
| `PREFIX=`, `DESTDIR=` | `CMAKE_INSTALL_PREFIX` | The usual install settings. |

The comments at the top of the `Makefile` give all settings. When a
setting changes, the next `make` configures the build directory again.

The voice files of Microsoft and Apple are not in this repository. The
build downloads them from the Internet Archive into `sources/`. For the
voices of Microsoft, you must have cabextract or 7z. For the PlainTalk
voices, you must have unar or unrar.

You can also use CMake directly:

```sh
cmake -S . -B build -DSC_PBX=asterisk -DSC_FETCH=OFF
cmake --build build
sudo cmake --install build --component asterisk
```

The pages for [Asterisk](asterisk.md), [FreeSWITCH](freeswitch.md),
[FreePBX](freepbx.md) and [live voices](live-voices.md) build one part at
a time.
