package joomlasql.script;

import com.intellij.lang.Language;

/**
 * A Joomla SQL script (install.sql, updates/*.sql) with #__ table names: the whole file is one host that gets SQL
 * injected around the #__, so that #__kunena_messages resolves to the table with the prefix of the site.
 */
public final class JoomlaSqlLanguage extends Language {

    public static final JoomlaSqlLanguage INSTANCE = new JoomlaSqlLanguage();

    private JoomlaSqlLanguage() {
        super("JoomlaSQL");
    }

    @Override
    public String getDisplayName() {
        return "Joomla SQL script";
    }
}
