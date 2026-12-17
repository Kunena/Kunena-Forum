package joomlasql.script;

import com.intellij.lang.Language;
import com.intellij.lang.injection.MultiHostInjector;
import com.intellij.lang.injection.MultiHostRegistrar;
import com.intellij.openapi.util.TextRange;
import com.intellij.psi.PsiElement;
import joomlasql.TablePrefix;

import java.util.List;

/** Injects SQL into a whole Joomla SQL script, with every #__ replaced by the table prefix. */
public final class ScriptSqlInjector implements MultiHostInjector {

    private static final String PLACEHOLDER = "#__";

    @Override
    public List<? extends Class<? extends PsiElement>> elementsToInjectIn() {
        return List.of(ScriptBody.class);
    }

    @Override
    public void getLanguagesToInject(MultiHostRegistrar registrar, PsiElement context) {
        Language sql = Language.findLanguageByID("SQL");

        if (sql == null || !(context instanceof ScriptBody body)) {
            return;
        }

        String text = body.getText();
        String prefix = TablePrefix.of(body.getProject());

        registrar.startInjecting(sql);

        String before = "";
        int start = 0;
        int found;

        while ((found = text.indexOf(PLACEHOLDER, start)) >= 0) {
            if (found > start) {
                registrar.addPlace(before, null, body, new TextRange(start, found));
                before = "";
            }

            before += prefix;
            start = found + PLACEHOLDER.length();
        }

        registrar.addPlace(before, null, body, new TextRange(start, text.length()));
        registrar.doneInjecting();
    }
}
