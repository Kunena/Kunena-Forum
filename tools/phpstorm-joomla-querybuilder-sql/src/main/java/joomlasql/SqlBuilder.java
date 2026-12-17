package joomlasql;

import com.intellij.psi.PsiElement;
import com.jetbrains.php.lang.psi.elements.ArrayCreationExpression;
import com.jetbrains.php.lang.psi.elements.ArrayHashElement;
import com.jetbrains.php.lang.psi.elements.ConcatenationExpression;
import com.jetbrains.php.lang.psi.elements.MethodReference;
import com.jetbrains.php.lang.psi.elements.ParenthesizedExpression;
import com.jetbrains.php.lang.psi.elements.PhpExpression;
import com.jetbrains.php.lang.psi.elements.PhpPsiElement;
import com.jetbrains.php.lang.psi.elements.StringLiteralExpression;

import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

/**
 * Builds one SQL statement from the query builder calls of a query, in SQL clause order.
 * Returns null when a table is not a plain string (a variable, a subquery...): the columns could not resolve.
 */
final class SqlBuilder {

    private final String prefix;
    private boolean incomplete;

    private String type = "SELECT";
    private Fragment table;
    private final List<Fragment> select = new ArrayList<>();
    private final List<Fragment> from = new ArrayList<>();
    private final List<Fragment> joins = new ArrayList<>();
    private final List<Fragment> where = new ArrayList<>();
    private final List<Fragment> having = new ArrayList<>();
    private final List<Fragment> group = new ArrayList<>();
    private final List<Fragment> order = new ArrayList<>();
    private final List<Fragment> set = new ArrayList<>();
    private final List<Fragment> columns = new ArrayList<>();
    private final List<Fragment> rows = new ArrayList<>();

    private SqlBuilder(String prefix) {
        this.prefix = prefix;
    }

    static Fragment build(List<MethodReference> calls, String prefix) {
        SqlBuilder builder = new SqlBuilder(prefix);

        for (MethodReference call : calls) {
            builder.add(call);
        }

        return builder.incomplete ? null : builder.render();
    }

    private enum Context { TABLE, NAME, VALUE }

    private void add(MethodReference call) {
        PsiElement[] args = call.getParameters();
        PsiElement first = args.length > 0 ? args[0] : null;
        PsiElement second = args.length > 1 ? args[1] : null;

        switch (QueryCalls.name(call)) {
            case "select" -> addTo(select, list(first, ", ", Context.NAME));
            case "from" -> addTable(from, first, second);
            case "where", "andwhere", "orwhere", "having" -> {
                String name = QueryCalls.name(call);
                String glue = plainText(second, name.equals("andwhere") ? "OR" : "AND");
                Fragment conditions = list(first, " " + glue + " ", Context.VALUE);

                if (conditions != null && !conditions.isEmpty()) {
                    List<Fragment> target = name.equals("having") ? having : where;
                    Fragment item = new Fragment();

                    if (!target.isEmpty()) {
                        item.add(name.equals("orwhere") ? " OR " : " AND ");
                    }

                    target.add(item.add("(").add(conditions).add(")"));
                }
            }
            case "wherein", "wherenotin" -> {
                Fragment column = expression(first, Context.NAME);

                if (column != null) {
                    Fragment item = new Fragment();

                    if (!where.isEmpty()) {
                        item.add(" AND ");
                    }

                    where.add(item.add(column).add(QueryCalls.name(call).equals("wherein") ? " IN (?)" : " NOT IN (?)"));
                }
            }
            case "join" -> addJoin(plainText(first, "INNER").toUpperCase(Locale.ROOT) + " JOIN ", second,
                args.length > 2 ? args[2] : null);
            case "innerjoin" -> addJoin("INNER JOIN ", first, second);
            case "leftjoin" -> addJoin("LEFT JOIN ", first, second);
            case "rightjoin" -> addJoin("RIGHT JOIN ", first, second);
            case "outerjoin" -> addJoin("LEFT OUTER JOIN ", first, second);
            case "group" -> addTo(group, list(first, ", ", Context.NAME));
            case "order" -> addTo(order, list(first, ", ", Context.NAME));
            case "set" -> addTo(set, list(first, plainText(second, ",").trim() + " ", Context.VALUE));
            case "columns" -> addTo(columns, list(first, ", ", Context.NAME));
            case "values" -> addTo(rows, list(first, "), (", Context.VALUE));
            case "update", "insert", "delete" -> {
                type = QueryCalls.name(call).toUpperCase(Locale.ROOT);

                if (first != null) {
                    table = list(first, ", ", Context.TABLE);
                    incomplete |= table == null;
                }
            }
            default -> {
            }
        }
    }

    private static void addTo(List<Fragment> target, Fragment fragment) {
        if (fragment != null && !fragment.isEmpty()) {
            target.add(fragment);
        }
    }

    private void addTable(List<Fragment> target, PsiElement tables, PsiElement alias) {
        Fragment fragment = list(tables, ", ", Context.TABLE);

        if (fragment == null) {
            incomplete = true;
            return;
        }

        if (alias != null) {
            Fragment name = expression(alias, Context.NAME);

            if (name != null) {
                fragment.add(" AS ").add(name);
            }
        }

        addTo(target, fragment);
    }

    private void addJoin(String keyword, PsiElement joined, PsiElement condition) {
        Fragment fragment = expression(joined, Context.TABLE);

        if (fragment == null) {
            incomplete = true;
            return;
        }

        Fragment join = Fragment.text(" " + keyword).add(fragment);

        if (condition != null) {
            Fragment on = expression(condition, Context.VALUE);

            if (on != null && !on.isEmpty()) {
                join.add(" ON ").add(on);
            }
        }

        joins.add(join);
    }

    /** An array of SQL parts joined by the separator, or one part. */
    private Fragment list(PsiElement element, String separator, Context context) {
        PsiElement value = unwrap(element);

        if (!(value instanceof ArrayCreationExpression array)) {
            return expression(value, context);
        }

        List<Fragment> parts = new ArrayList<>();

        for (PsiElement child : array.getChildren()) {
            PsiElement item = arrayValue(child);

            if (item == null) {
                continue;
            }

            Fragment part = expression(item, context);

            if (part == null) {
                return null;
            }

            addTo(parts, part);
        }

        return Fragment.join(parts, separator);
    }

    private static PsiElement arrayValue(PsiElement child) {
        if (child instanceof ArrayHashElement hash) {
            return hash.getValue();
        }

        if (child instanceof PhpExpression) {
            return child;
        }

        return child instanceof PhpPsiElement wrapper ? wrapper.getFirstPsiChild() : null;
    }

    /** The SQL of one PHP expression; an unknown value becomes ?, an unknown table null. */
    private Fragment expression(PsiElement element, Context context) {
        Fragment fragment = known(unwrap(element), context);

        if (fragment != null) {
            return fragment;
        }

        return context == Context.TABLE ? null : Fragment.text("?");
    }

    private Fragment known(PsiElement element, Context context) {
        if (element instanceof StringLiteralExpression literal) {
            return Fragment.literal(literal, prefix);
        }

        if (element instanceof ConcatenationExpression concatenation) {
            Fragment left = expression(concatenation.getLeftOperand(), context);
            Fragment right = expression(concatenation.getRightOperand(), context);

            return left == null || right == null ? null : left.add(right);
        }

        if (element instanceof MethodReference call) {
            String name = QueryCalls.name(call);
            PsiElement[] args = call.getParameters();

            if (QueryCalls.NAME_METHODS.contains(name) && args.length > 0) {
                Fragment names = list(args[0], ", ", context == Context.TABLE ? Context.TABLE : Context.NAME);

                if (names != null && args.length > 1 && !(unwrap(args[1]) instanceof ArrayCreationExpression)) {
                    Fragment alias = known(unwrap(args[1]), Context.NAME);

                    if (alias != null) {
                        names.add(" AS ").add(alias);
                    }
                }

                return names;
            }
        }

        return null;
    }

    private static PsiElement unwrap(PsiElement element) {
        PsiElement current = element;

        while (current instanceof ParenthesizedExpression parenthesized && parenthesized.getArgument() != null) {
            current = parenthesized.getArgument();
        }

        return current;
    }

    /** The value of a plain string argument such as a glue or a join type, not injected. */
    private static String plainText(PsiElement element, String fallback) {
        return unwrap(element) instanceof StringLiteralExpression literal && !literal.getContents().isBlank()
            ? literal.getContents().trim()
            : fallback;
    }

    private Fragment render() {
        Fragment sql = new Fragment();

        switch (type) {
            case "UPDATE" -> {
                if (table == null || set.isEmpty()) {
                    return null;
                }

                sql.add("UPDATE ").add(table);
                joins.forEach(sql::add);
                sql.add(" SET ").add(Fragment.join(set, ", "));
                addWhere(sql);
            }
            case "INSERT" -> {
                if (table == null) {
                    return null;
                }

                sql.add("INSERT INTO ").add(table);

                if (!columns.isEmpty()) {
                    sql.add(" (").add(Fragment.join(columns, ", ")).add(")");
                }

                if (!rows.isEmpty()) {
                    sql.add(" VALUES (").add(Fragment.join(rows, "), (")).add(")");
                } else if (!set.isEmpty()) {
                    sql.add(" SET ").add(Fragment.join(set, ", "));
                } else {
                    return null;
                }
            }
            case "DELETE" -> {
                Fragment target = table != null ? table : from.isEmpty() ? null : from.getFirst();

                if (target == null) {
                    return null;
                }

                sql.add("DELETE FROM ").add(target);
                addWhere(sql);
            }
            default -> {
                if (from.isEmpty()) {
                    return null;
                }

                sql.add("SELECT ").add(select.isEmpty() ? Fragment.text("*") : Fragment.join(select, ", "));
                sql.add(" FROM ").add(Fragment.join(from, ", "));
                joins.forEach(sql::add);
                addWhere(sql);

                if (!group.isEmpty()) {
                    sql.add(" GROUP BY ").add(Fragment.join(group, ", "));
                }

                if (!having.isEmpty()) {
                    sql.add(" HAVING ");
                    having.forEach(sql::add);
                }

                if (!order.isEmpty()) {
                    sql.add(" ORDER BY ").add(Fragment.join(order, ", "));
                }
            }
        }

        return sql;
    }

    private void addWhere(Fragment sql) {
        if (!where.isEmpty()) {
            sql.add(" WHERE ");
            where.forEach(sql::add);
        }
    }
}
