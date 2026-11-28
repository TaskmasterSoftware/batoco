"""Small, checked hardware-only extensions to the pinned chips CPC core."""


def cassette_core(core):
    def replace(old, new):
        nonlocal core
        if core.count(old) != 1:
            raise RuntimeError(f"Cannot locate unique pinned CPC core anchor: {old[:80]}")
        core = core.replace(old, new)

    # Supply the external signal, leaving ROM cassette routines untouched.
    anchor = "            ppi_pins |= I8255_PB4;  // PAL (50Hz)"
    replace(anchor, anchor + "\n            if (cassette_input()) ppi_pins |= I8255_PB7;")

    # The 664 has the same devices, but only 64 KB RAM and its own OS/BASIC.
    # Do not run its ROMs on a banked 128 KB 6128 and call that a 664 test.
    replace("    CPC_TYPE_464,", "    CPC_TYPE_464,\n    CPC_TYPE_664,")
    descriptor = """        struct {
            chips_range_t os;
            chips_range_t basic;
            chips_range_t amsdos;
        } cpc6128;"""
    replace(descriptor, descriptor + "\n" + descriptor.replace("cpc6128", "cpc664"))
    start = core.index("    } else if (CPC_TYPE_6128 == desc->type) {")
    end = core.index("    } else { // KC Compact", start)
    init = core[start:end]
    replace(init, init + init.replace("CPC_TYPE_6128", "CPC_TYPE_664")
            .replace("cpc6128", "cpc664"))
    replace("""    if (CPC_TYPE_6128 == sys->type) {
        ram_config_index = ram_config & 7;""",
            """    if (CPC_TYPE_6128 == sys->type || CPC_TYPE_664 == sys->type) {
        ram_config_index = (CPC_TYPE_6128 == sys->type) ? ram_config & 7 : 0;""")
    # Keep unused quickload helpers consistent too; these tests never call them.
    replace("            case CPC_TYPE_6128:\n",
            "            case CPC_TYPE_664:\n            case CPC_TYPE_6128:\n")
    replace("        case CPC_TYPE_6128:\n        case CPC_TYPE_KCCOMPACT:",
            "        case CPC_TYPE_664:\n        case CPC_TYPE_6128:\n        case CPC_TYPE_KCCOMPACT:")
    return core
