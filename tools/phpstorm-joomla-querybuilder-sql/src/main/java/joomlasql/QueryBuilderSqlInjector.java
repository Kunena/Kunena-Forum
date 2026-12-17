package joomlasql;

import com.intellij.lang.Language;
import com.intellij.lang.injection.MultiHostInjector;
import com.intellij.lang.injection.MultiHostRegistrar;
import com.intellij.openapi.project.DumbService;
import com.intellij.openapi.util.TextRange;
import com.intellij.psi.PsiElement;
import com.jetbrains.php.lang.psi.elements.MethodReference;
import com.jetbrains.php.lang.psi.elements.StringLiteralExpression;

import java.util.ArrayList;
import java.util.List;

/**
 * Injects SQL into a string argument of the Joomla query builder. The injected text is the whole statement built from
 * every call on the query, so that aliases and tables resolve; only the parts of this string are editable.
 */
public final class QueryBuilderSqlInjector implements MultiHostInjector {

    private record Place(String prefix, TextRange range) {
    }

    @Override
    public List<? extends Class<? extends PsiElement>> elementsToInjectIn() {
        return List.of(StringLiteralExpression.class);
    }

    @Override
    public void getLanguagesToInject(MultiHostRegistrar registrar, PsiElement context) {
        if (!(context instanceof StringLiteralExpression literal) || DumbService.isDumb(context.getProject())) {
            return;
        }

        Language sql = Language.findLanguageByID("SQL");
        MethodReference call = sql == null ? null : QueryCalls.enclosingQueryCall(literal);

        if (call == null) {
            return;
        }

        Fragment statement = SqlBuilder.build(QueryCalls.sameQuery(call), TablePrefix.of(literal.getProject()));

        if (statement == null) {
            return;
        }

        List<Place> places = new ArrayList<>();
        StringBuilder text = new StringBuilder();

        for (Fragment.Piece piece : statement.pieces) {
            if (piece.host() == literal) {
                places.add(new Place(text.toString(), piece.range()));
                text.setLength(0);
            } else {
                text.append(piece.render());
            }
        }

        if (places.isEmpty()) {
            return;
        }

        registrar.startInjecting(sql);

        for (int i = 0; i < places.size(); i++) {
            Place place = places.get(i);
            registrar.addPlace(place.prefix(), i == places.size() - 1 ? text.toString() : null, literal, place.range());
        }

        registrar.doneInjecting();
    }
}
