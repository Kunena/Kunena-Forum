package joomlasql;

import com.intellij.openapi.util.TextRange;
import com.jetbrains.php.lang.psi.elements.StringLiteralExpression;

import java.util.ArrayList;
import java.util.List;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/**
 * A piece of SQL: a sequence of fixed text and of ranges of PHP string literals.
 * Only the ranges of one literal become injected SQL; the rest is the prefix and suffix around it.
 */
final class Fragment {

    /** {@code #__} (the table prefix placeholder) and {@code :name} (a bound parameter). */
    private static final Pattern SPECIAL = Pattern.compile("#__|(?<!:):[A-Za-z_][A-Za-z0-9_]*");

    record Piece(String text, StringLiteralExpression host, TextRange range) {
        String render() {
            return host == null ? text : range.substring(host.getText());
        }
    }

    final List<Piece> pieces = new ArrayList<>();

    static Fragment text(String text) {
        Fragment fragment = new Fragment();
        fragment.add(text);
        return fragment;
    }

    /** The value of a literal, with #__ replaced by the prefix and :name by ?; null if it is not a plain string. */
    static Fragment literal(StringLiteralExpression literal, String prefix) {
        if (literal.isHeredoc() || (!literal.isSingleQuote() && literal.getContents().contains("$"))) {
            return null;
        }

        TextRange value = literal.getValueRange();
        String raw = value.substring(literal.getText());
        Fragment fragment = new Fragment();
        Matcher matcher = SPECIAL.matcher(raw);
        int last = 0;

        while (matcher.find()) {
            fragment.addHost(literal, value.getStartOffset() + last, value.getStartOffset() + matcher.start());
            fragment.add(matcher.group().equals("#__") ? prefix : "?");
            last = matcher.end();
        }

        fragment.addHost(literal, value.getStartOffset() + last, value.getEndOffset());

        return fragment;
    }

    Fragment add(String text) {
        if (!text.isEmpty()) {
            pieces.add(new Piece(text, null, null));
        }

        return this;
    }

    Fragment add(Fragment other) {
        pieces.addAll(other.pieces);

        return this;
    }

    private void addHost(StringLiteralExpression host, int start, int end) {
        if (end > start) {
            pieces.add(new Piece(null, host, new TextRange(start, end)));
        }
    }

    boolean isEmpty() {
        return pieces.isEmpty();
    }

    static Fragment join(List<Fragment> parts, String separator) {
        Fragment joined = new Fragment();

        for (int i = 0; i < parts.size(); i++) {
            if (i > 0) {
                joined.add(separator);
            }

            joined.add(parts.get(i));
        }

        return joined;
    }
}
