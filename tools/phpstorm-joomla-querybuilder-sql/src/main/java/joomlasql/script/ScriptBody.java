package joomlasql.script;

import com.intellij.psi.LiteralTextEscaper;
import com.intellij.psi.PsiLanguageInjectionHost;
import com.intellij.psi.impl.source.tree.LeafElement;
import com.intellij.psi.impl.source.tree.LeafPsiElement;
import com.intellij.psi.tree.IElementType;

/** The whole text of a Joomla SQL script, as one element that SQL is injected into. */
public final class ScriptBody extends LeafPsiElement implements PsiLanguageInjectionHost {

    ScriptBody(IElementType type, CharSequence text) {
        super(type, text);
    }

    @Override
    public boolean isValidHost() {
        return true;
    }

    @Override
    public PsiLanguageInjectionHost updateText(String text) {
        LeafElement replaced = replaceWithText(text);

        return replaced instanceof PsiLanguageInjectionHost host ? host : this;
    }

    @Override
    public LiteralTextEscaper<? extends PsiLanguageInjectionHost> createLiteralTextEscaper() {
        return LiteralTextEscaper.createSimple(this, false);
    }

    @Override
    public String toString() {
        return "ScriptBody";
    }
}
