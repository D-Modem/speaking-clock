# SPDX-License-Identifier: GPL-2.0-or-later
#
# The build of the speaking clock: the PBX modules, our synthesisers,
# sclock-render and the voice data of Microsoft and Apple.
#
#   cmake -S . -B build && cmake --build build
#   sudo cmake --install build                       # all
#   sudo cmake --install build --component asterisk  # one component
#
# The Makefile calls CMake (make, make install, make install asterisk, ...).
# docs/building.md tells about the options.
#
# Install components:
#   asterisk    app_speakingclock.so, speakingclock.conf (if there is no
#               file), voices/ into the sounds directory of Asterisk
#   freeswitch  mod_speakingclock.so, speakingclock.conf.xml (if there is no
#               file), voices/ into the sounds directory of FreeSWITCH
#   mssam       mssam, and its voice data (with SC_FETCH)
#   macintalk   macintalk, and its voice data (with SC_FETCH)
#   tts         dmodem-tts and one link for each live voice (FreePBX)
#   freepbx     the FreePBX module into the modules directory of FreePBX,
#               then fwconsole installs it (with SC_FWCONSOLE)
cmake_minimum_required(VERSION 3.16)
project(speaking_clock C)

include(GNUInstallDirs)
find_package(PkgConfig QUIET)
find_package(Python3 COMPONENTS Interpreter QUIET)
find_package(Threads REQUIRED)
find_library(MATH_LIBRARY m)

set(SC_PBX "auto" CACHE STRING
    "The PBX modules to build: auto (the PBXs that are installed), or a list of asterisk, freeswitch and freepbx, or none")
option(SC_SYNTH "Build the synthesisers (synth/mssam, synth/macintalk)" ON)
option(SC_FWCONSOLE "make install freepbx: run fwconsole to install the FreePBX module" ON)
option(SC_FETCH "Download the voice data of Microsoft and Apple into sources/" ON)
set(SC_SOURCES_DIR ${CMAKE_CURRENT_SOURCE_DIR}/sources CACHE PATH
    "Where the downloaded voice data goes")

if (NOT CMAKE_BUILD_TYPE AND NOT CMAKE_CONFIGURATION_TYPES)
    set(CMAKE_BUILD_TYPE RelWithDebInfo CACHE STRING "The build type" FORCE)
endif ()
add_compile_options(-Wall)

# sc_link_math(TARGET): link TARGET with the math library, if there is one.
function(sc_link_math target)
    if (MATH_LIBRARY)
        target_link_libraries(${target} PRIVATE ${MATH_LIBRARY})
    endif ()
endfunction()

# sc_install_if_missing(SOURCE DIRECTORY NAME COMPONENT): install SOURCE as
# DIRECTORY/NAME only if that file does not exist, so that an install does
# not overwrite the configuration of a user.
function(sc_install_if_missing source directory name component)
    install(CODE "
        set(_file \"\$ENV{DESTDIR}${directory}/${name}\")
        if (NOT EXISTS \"\${_file}\")
            file(INSTALL \"${source}\" DESTINATION \"${directory}\"
                RENAME \"${name}\" PERMISSIONS OWNER_READ OWNER_WRITE GROUP_READ WORLD_READ)
        endif ()" COMPONENT ${component})
endfunction()

# sc_install_voices(DIRECTORY COMPONENT): install voices/ and NOTICE.md into
# DIRECTORY/speaking-clock.
function(sc_install_voices directory component)
    install(DIRECTORY voices/ DESTINATION ${directory}/speaking-clock
            COMPONENT ${component})
    install(FILES NOTICE.md DESTINATION ${directory}/speaking-clock
            COMPONENT ${component})
endfunction()

# sc_first_dir(VAR DEFAULT CANDIDATES...): set VAR to the first candidate
# directory that exists, else to DEFAULT.
function(sc_first_dir var default)
    foreach (_d ${ARGN})
        if (EXISTS ${_d})
            set(${var} ${_d} PARENT_SCOPE)
            return()
        endif ()
    endforeach ()
    set(${var} ${default} PARENT_SCOPE)
endfunction()

# ---- which PBXs

# Asterisk: its headers in ASTERISK_INCLUDE
set(ASTERISK_INCLUDE /usr/include CACHE PATH "The headers of Asterisk")
set(_have_asterisk OFF)
if (EXISTS ${ASTERISK_INCLUDE}/asterisk.h)
    set(_have_asterisk ON)
endif ()

# FreeSWITCH: pkg-config freeswitch, or its headers in FS_INCLUDE
set(FS_INCLUDE "" CACHE PATH "The headers of FreeSWITCH (default: pkg-config freeswitch)")
set(_have_freeswitch OFF)
if (PKG_CONFIG_FOUND AND NOT FS_INCLUDE)
    pkg_check_modules(FREESWITCH QUIET freeswitch)
endif ()
if (FREESWITCH_FOUND)
    set(_have_freeswitch ON)
else ()
    if (NOT FS_INCLUDE)
        foreach (_dir /usr/include/freeswitch /usr/local/freeswitch/include/freeswitch)
            if (EXISTS ${_dir}/switch.h)
                set(FS_INCLUDE ${_dir})
                break()
            endif ()
        endforeach ()
    endif ()
    if (FS_INCLUDE AND EXISTS ${FS_INCLUDE}/switch.h)
        set(_have_freeswitch ON)
    endif ()
endif ()

# FreePBX: fwconsole, or /etc/freepbx.conf
find_program(FWCONSOLE fwconsole PATHS /usr/sbin /usr/local/sbin /var/lib/asterisk/bin)
set(_have_freepbx OFF)
if (FWCONSOLE OR EXISTS /etc/freepbx.conf)
    set(_have_freepbx ON)
endif ()

string(REPLACE " " ";" _pbx "${SC_PBX}")
if (_pbx STREQUAL "auto")
    set(_pbx "")
    if (_have_asterisk)
        list(APPEND _pbx asterisk)
    endif ()
    if (_have_freeswitch)
        list(APPEND _pbx freeswitch)
    endif ()
    if (_have_freepbx)
        list(APPEND _pbx freepbx)
    endif ()
elseif (_pbx STREQUAL "none")
    set(_pbx "")
endif ()
foreach (_p IN LISTS _pbx)
    if (NOT _p MATCHES "^(asterisk|freeswitch|freepbx)$")
        message(FATAL_ERROR "SC_PBX: \"${_p}\" is not asterisk, freeswitch or freepbx")
    endif ()
endforeach ()

if (_pbx)
    message(STATUS "Building for: ${_pbx}")
elseif (SC_PBX STREQUAL "none")
    message(STATUS "SC_PBX=none: building only the synthesisers and sclock-render.")
else ()
    message(STATUS "No Asterisk or FreeSWITCH headers found: building only the "
                   "synthesisers and sclock-render. Install asterisk-dev or "
                   "libfreeswitch-dev, or set SC_PBX=asterisk or SC_PBX=freeswitch "
                   "with ASTERISK_INCLUDE or FS_INCLUDE.")
endif ()

# ---- sclock-render: what a caller hears, without a PBX
add_executable(sclock-render core/sclock-render.c core/speakingclock.c)
set_target_properties(sclock-render PROPERTIES
    RUNTIME_OUTPUT_DIRECTORY ${CMAKE_BINARY_DIR}/core)
target_link_libraries(sclock-render PRIVATE Threads::Threads)
sc_link_math(sclock-render)

# ("make core" built sclock-render before CMake)
add_custom_target(core DEPENDS sclock-render)

enable_testing()
add_test(NAME sclock-render
    COMMAND sclock-render -v ${CMAKE_CURRENT_SOURCE_DIR}/voices tim-pat-simmons
            1762791295 30 ${CMAKE_BINARY_DIR}/sclock-test.sln Europe/London)

# ---- app_speakingclock.so for Asterisk
if ("asterisk" IN_LIST _pbx)
    if (NOT _have_asterisk)
        message(FATAL_ERROR "SC_PBX has asterisk, but ${ASTERISK_INCLUDE}/asterisk.h does not exist. Set ASTERISK_INCLUDE.")
    endif ()
    # The directories: pkg-config asterisk, else the directory of the
    # distribution
    set(_modules "")
    if (PKG_CONFIG_FOUND)
        pkg_get_variable(_modules asterisk modulesdir)
    endif ()
    if (NOT _modules)
        if (CMAKE_LIBRARY_ARCHITECTURE AND EXISTS /usr/lib/${CMAKE_LIBRARY_ARCHITECTURE}/asterisk/modules)
            set(_modules /usr/lib/${CMAKE_LIBRARY_ARCHITECTURE}/asterisk/modules)
        else ()
            set(_modules /usr/lib/asterisk/modules)
        endif ()
    endif ()
    set(ASTERISK_MODULES_DIR ${_modules} CACHE PATH "Where the Asterisk module goes")
    set(ASTERISK_CONF_DIR /etc/asterisk CACHE PATH "Where speakingclock.conf goes")
    set(ASTERISK_SOUNDS_DIR /var/lib/asterisk/sounds CACHE PATH
        "The sounds directory of Asterisk (the voices go into speaking-clock/)")

    add_library(app_speakingclock MODULE asterisk/app_speakingclock.c)
    set_target_properties(app_speakingclock PROPERTIES
        PREFIX "" LIBRARY_OUTPUT_DIRECTORY ${CMAKE_BINARY_DIR}/asterisk)
    target_include_directories(app_speakingclock PRIVATE ${ASTERISK_INCLUDE})
    target_compile_definitions(app_speakingclock PRIVATE _GNU_SOURCE
        AST_MODULE="app_speakingclock"
        AST_MODULE_SELF_SYM=__internal_app_speakingclock_self)
    # (Clang: utils.h of Asterisk declares the cleanup of RAII_VAR with a
    # block type)
    if (CMAKE_C_COMPILER_ID MATCHES "Clang")
        target_compile_options(app_speakingclock PRIVATE -fblocks)
    endif ()
    target_link_libraries(app_speakingclock PRIVATE Threads::Threads)
    sc_link_math(app_speakingclock)

    install(TARGETS app_speakingclock LIBRARY DESTINATION ${ASTERISK_MODULES_DIR}
            COMPONENT asterisk)
    sc_install_if_missing(${CMAKE_CURRENT_SOURCE_DIR}/asterisk/speakingclock.conf.sample
                          ${ASTERISK_CONF_DIR} speakingclock.conf asterisk)
    sc_install_voices(${ASTERISK_SOUNDS_DIR} asterisk)
    # ("make asterisk" built the module before CMake)
    add_custom_target(asterisk DEPENDS app_speakingclock)
endif ()

# ---- mod_speakingclock.so for FreeSWITCH
if ("freeswitch" IN_LIST _pbx)
    if (NOT _have_freeswitch)
        message(FATAL_ERROR "SC_PBX has freeswitch, but pkg-config freeswitch and FS_INCLUDE found no headers. Set FS_INCLUDE.")
    endif ()
    # The directories: pkg-config freeswitch, else the first that exists
    # ("first of" each list)
    foreach (_v modules conf sounds)
        set(_fs_${_v} "")
        if (FREESWITCH_FOUND)
            pkg_get_variable(_fs_${_v} freeswitch ${_v}dir)
        endif ()
    endforeach ()
    if (NOT _fs_modules)
        sc_first_dir(_fs_modules /usr/lib/freeswitch/mod
                     /usr/lib/freeswitch/mod /usr/local/freeswitch/mod)
    endif ()
    if (NOT _fs_conf)
        sc_first_dir(_fs_conf /etc/freeswitch /etc/freeswitch /usr/local/freeswitch/conf)
    endif ()
    if (NOT _fs_sounds)
        sc_first_dir(_fs_sounds /usr/share/freeswitch/sounds
                     /usr/share/freeswitch/sounds /usr/local/freeswitch/sounds)
    endif ()
    set(FREESWITCH_MODULES_DIR ${_fs_modules} CACHE PATH "Where the FreeSWITCH module goes")
    set(FREESWITCH_CONF_DIR ${_fs_conf} CACHE PATH
        "The configuration directory of FreeSWITCH (speakingclock.conf.xml goes into autoload_configs/)")
    set(FREESWITCH_SOUNDS_DIR ${_fs_sounds} CACHE PATH
        "The sounds directory of FreeSWITCH (the voices go into speaking-clock/)")

    add_library(mod_speakingclock MODULE freeswitch/mod_speakingclock.c core/speakingclock.c)
    set_target_properties(mod_speakingclock PROPERTIES
        PREFIX "" LIBRARY_OUTPUT_DIRECTORY ${CMAKE_BINARY_DIR}/freeswitch)
    target_include_directories(mod_speakingclock PRIVATE core)
    target_compile_definitions(mod_speakingclock PRIVATE _GNU_SOURCE)
    if (FREESWITCH_FOUND)
        target_compile_options(mod_speakingclock PRIVATE ${FREESWITCH_CFLAGS})
        target_link_libraries(mod_speakingclock PRIVATE ${FREESWITCH_LDFLAGS})
    else ()
        target_include_directories(mod_speakingclock PRIVATE ${FS_INCLUDE})
    endif ()
    target_link_libraries(mod_speakingclock PRIVATE Threads::Threads)
    sc_link_math(mod_speakingclock)

    install(TARGETS mod_speakingclock LIBRARY DESTINATION ${FREESWITCH_MODULES_DIR}
            COMPONENT freeswitch)
    sc_install_if_missing(${CMAKE_CURRENT_SOURCE_DIR}/freeswitch/speakingclock.conf.xml
                          ${FREESWITCH_CONF_DIR}/autoload_configs speakingclock.conf.xml
                          freeswitch)
    sc_install_voices(${FREESWITCH_SOUNDS_DIR} freeswitch)
    # ("make freeswitch" built the module before CMake)
    add_custom_target(freeswitch DEPENDS mod_speakingclock)
endif ()

# sc_missing_pbx(NAME HINT): when the configure step did not select the
# module NAME, make the target NAME stop with HINT. Without it, "make NAME"
# stops with "No rule to make target".
function(sc_missing_pbx name hint)
    add_custom_target(${name}
        COMMAND ${CMAKE_COMMAND} -E echo "The ${name} module is not in this build. ${hint}"
        COMMAND ${CMAKE_COMMAND} -E false
        VERBATIM)
endfunction()

if (NOT "asterisk" IN_LIST _pbx)
    sc_missing_pbx(asterisk
        "The build did not find asterisk.h in ${ASTERISK_INCLUDE}. Install the development headers of your Asterisk version, or set ASTERISK_INCLUDE=<folder of asterisk.h> (make) or -DASTERISK_INCLUDE (CMake). Refer to docs/asterisk.md.")
endif ()
if (NOT "freeswitch" IN_LIST _pbx)
    sc_missing_pbx(freeswitch
        "The build did not find the FreeSWITCH headers. Install libfreeswitch-dev, or set FS_INCLUDE=<folder of switch.h>. Refer to docs/freeswitch.md.")
endif ()

# ---- the synthesisers, their voice data and dmodem-tts

# sc_synth(NAME FETCH_SCRIPT STAMP_FILE CFLAGS PATTERNS...): build
# synth/NAME/NAME.c as NAME, with the voice directory
# DATADIR/NAME compiled in. With SC_FETCH, the target voices-NAME runs
# tools/FETCH_SCRIPT into SC_SOURCES_DIR/NAME (it makes STAMP_FILE), "all"
# includes it, and the install also installs the files that agree with
# PATTERNS. The targets test-NAME speak a sentence with each voice.
function(sc_synth name fetch stamp cflags)
    set(_voicedir ${CMAKE_INSTALL_FULL_DATADIR}/${name})
    set(_sources ${SC_SOURCES_DIR}/${name})
    add_executable(${name} synth/${name}/${name}.c)
    set_target_properties(${name} PROPERTIES
        RUNTIME_OUTPUT_DIRECTORY ${CMAKE_BINARY_DIR}/synth/${name})
    target_compile_definitions(${name} PRIVATE VOICEDIR="${_voicedir}")
    target_compile_options(${name} PRIVATE -Wextra ${cflags})
    sc_link_math(${name})
    install(TARGETS ${name} RUNTIME DESTINATION ${CMAKE_INSTALL_BINDIR} COMPONENT ${name})

    add_custom_command(OUTPUT ${_sources}/${stamp}
        COMMAND ${Python3_EXECUTABLE} ${CMAKE_CURRENT_SOURCE_DIR}/tools/${fetch} ${_sources}
        COMMENT "Downloading the voice data of ${name} into ${_sources}"
        VERBATIM USES_TERMINAL)
    if (SC_FETCH)
        add_custom_target(voices-${name} ALL DEPENDS ${_sources}/${stamp})
        # (the patterns are globbed at install time, after the download)
        set(_globs "")
        foreach (_p ${ARGN})
            string(APPEND _globs " \"${_sources}/${_p}\"")
        endforeach ()
        install(CODE "
            file(GLOB _files ${_globs})
            file(INSTALL \${_files} DESTINATION \"${_voicedir}\"
                PERMISSIONS OWNER_READ OWNER_WRITE GROUP_READ WORLD_READ)"
            COMPONENT ${name})
    else ()
        add_custom_target(voices-${name} DEPENDS ${_sources}/${stamp})
    endif ()
endfunction()

if (SC_SYNTH)
    if (NOT Python3_FOUND)
        message(FATAL_ERROR "The voice data needs Python 3 (or set SC_SYNTH=OFF)")
    endif ()
    sc_synth(mssam fetch-mssam.py sam.inv ""
             "*.inv" "*.tree" "*.tones" "cmudict.dict")
    sc_synth(macintalk fetch-macintalk.py fred.ttvd -Wno-missing-field-initializers
             "*.ttvd" "*.ttvw" "*.gtss")

    # test-mssam: speak a sentence with each voice of Microsoft
    set(_sentence "At the third stroke, it will be ten oh five and twenty seconds.")
    set(_cmds "")
    foreach (_v sam mike mary mike-tel mary-tel)
        list(APPEND _cmds COMMAND mssam -d ${SC_SOURCES_DIR}/mssam -v ${_v}
             -o ${CMAKE_BINARY_DIR}/mssam-${_v}.wav ${_sentence})
    endforeach ()
    add_custom_target(test-mssam ${_cmds} DEPENDS mssam voices-mssam VERBATIM)
    # test-macintalk: speak a sentence with each voice of Apple
    add_custom_target(test-macintalk
        COMMAND sh -c "for v in $($0 -d $1 -l | cut -d' ' -f1); do $0 -d $1 -v $v -o $2/macintalk-$v.wav \"$3\" && echo $2/macintalk-$v.wav; done"
                $<TARGET_FILE:macintalk> ${SC_SOURCES_DIR}/macintalk ${CMAKE_BINARY_DIR} ${_sentence}
        DEPENDS macintalk voices-macintalk VERBATIM)

    # dmodem-tts and a link for each live voice: a TTS engine for FreePBX
    # (docs/freepbx.md)
    set(MSSAM_VOICES sam mike mary mike-tel mary-tel)
    set(MACINTALK_VOICES albert bad-news bahh bells boing bubbles cellos deranged
        fred good-news hysterical junior kathy pipe-organ princess ralph
        trinoids whisper zarvox agnes agnes-hq bruce bruce-hq victoria victoria-hq)
    # ("make tts" builds the synthesisers that the links run)
    add_custom_target(tts DEPENDS mssam macintalk)
    install(PROGRAMS tools/dmodem-tts DESTINATION ${CMAKE_INSTALL_BINDIR} COMPONENT tts)
    set(_links "")
    foreach (_v ${MSSAM_VOICES})
        list(APPEND _links dmodem-tts-mssam-${_v})
    endforeach ()
    foreach (_v ${MACINTALK_VOICES})
        list(APPEND _links dmodem-tts-macintalk-${_v})
    endforeach ()
    install(CODE "
        set(_bin \"\$ENV{DESTDIR}${CMAKE_INSTALL_FULL_BINDIR}\")
        foreach (_link ${_links})
            message(STATUS \"Installing: \${_bin}/\${_link} -> dmodem-tts\")
            file(CREATE_LINK dmodem-tts \"\${_bin}/\${_link}\" SYMBOLIC)
        endforeach ()" COMPONENT tts)
endif ()

# ---- the FreePBX module
#
# The target freepbx makes build/freepbx/speakingclock-VERSION.tgz, for
# Module Admin (upload). The component freepbx installs the module into
# FREEPBX_MODULES_DIR, then runs fwconsole chown, fwconsole ma install
# speakingclock and fwconsole reload. The install of the component comes
# after the install of tts, so that the module finds the dmodem-tts links
# when "make install" installs all.
file(READ ${CMAKE_CURRENT_SOURCE_DIR}/freepbx/speakingclock/module.xml _module_xml)
string(REGEX MATCH "<version>([^<]+)</version>" _ "${_module_xml}")
set(FREEPBX_MODULE_VERSION ${CMAKE_MATCH_1})
file(GLOB_RECURSE _freepbx_files CONFIGURE_DEPENDS
     ${CMAKE_CURRENT_SOURCE_DIR}/freepbx/speakingclock/*)
set(_freepbx_tgz ${CMAKE_BINARY_DIR}/freepbx/speakingclock-${FREEPBX_MODULE_VERSION}.tgz)
add_custom_command(OUTPUT ${_freepbx_tgz}
    COMMAND ${CMAKE_COMMAND} -E make_directory ${CMAKE_BINARY_DIR}/freepbx
    COMMAND ${CMAKE_COMMAND} -E chdir ${CMAKE_CURRENT_SOURCE_DIR}/freepbx
            ${CMAKE_COMMAND} -E tar czf ${_freepbx_tgz} speakingclock
    DEPENDS ${_freepbx_files}
    COMMENT "Making the FreePBX module ${_freepbx_tgz}"
    VERBATIM)
if ("freepbx" IN_LIST _pbx)
    add_custom_target(freepbx ALL DEPENDS ${_freepbx_tgz})
else ()
    add_custom_target(freepbx DEPENDS ${_freepbx_tgz})
endif ()

find_program(PHP_EXECUTABLE php)
if (PHP_EXECUTABLE)
    add_test(NAME freepbx-unit
        COMMAND ${PHP_EXECUTABLE} ${CMAKE_CURRENT_SOURCE_DIR}/freepbx/test/unit.php)
endif ()

if ("freepbx" IN_LIST _pbx)
    # The modules directory: AMPWEBROOT of /etc/amportal.conf, else the
    # directory of a usual FreePBX
    set(_webroot /var/www/html)
    if (EXISTS /etc/amportal.conf)
        file(STRINGS /etc/amportal.conf _line REGEX "^AMPWEBROOT=")
        if (_line)
            string(REGEX REPLACE "^AMPWEBROOT=[ \t]*" "" _webroot "${_line}")
        endif ()
    endif ()
    set(FREEPBX_MODULES_DIR ${_webroot}/admin/modules CACHE PATH
        "The modules directory of FreePBX (the module goes into speakingclock/)")

    install(DIRECTORY freepbx/speakingclock DESTINATION ${FREEPBX_MODULES_DIR}
            COMPONENT freepbx)
    # fwconsole installs the module. It does not run with DESTDIR (a package
    # build), or without SC_FWCONSOLE, or without fwconsole.
    install(CODE "
        set(_fwconsole \"${FWCONSOLE}\")
        set(_use \"${SC_FWCONSOLE}\")
        if (NOT \"\$ENV{DESTDIR}\" STREQUAL \"\" OR NOT _use OR NOT _fwconsole)
            message(STATUS \"To install the FreePBX module, run: fwconsole chown; fwconsole ma install speakingclock; fwconsole reload\")
        else ()
            foreach (_args \"chown\" \"ma;install;speakingclock\" \"reload\")
                string(REPLACE \";\" \" \" _shown \"\${_args}\")
                message(STATUS \"Running: \${_fwconsole} \${_shown}\")
                execute_process(COMMAND \${_fwconsole} \${_args} RESULT_VARIABLE _rc)
                if (NOT _rc EQUAL 0)
                    message(FATAL_ERROR \"fwconsole \${_shown} failed (\${_rc})\")
                endif ()
            endforeach ()
        endif ()" COMPONENT freepbx)
endif ()

# clean-voices: remove the downloaded voice data (make distclean did this
# before CMake)
add_custom_target(clean-voices
    COMMAND ${CMAKE_COMMAND} -E remove_directory ${SC_SOURCES_DIR}/mssam
    COMMAND ${CMAKE_COMMAND} -E remove_directory ${SC_SOURCES_DIR}/macintalk
    VERBATIM)
