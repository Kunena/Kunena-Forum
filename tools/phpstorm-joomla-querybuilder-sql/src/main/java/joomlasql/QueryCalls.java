package joomlasql;

import com.intellij.psi.PsiElement;
import com.intellij.psi.PsiFile;
import com.intellij.psi.ResolveResult;
import com.intellij.psi.util.PsiTreeUtil;
import com.jetbrains.php.lang.psi.elements.ArrayCreationExpression;
import com.jetbrains.php.lang.psi.elements.ArrayHashElement;
import com.jetbrains.php.lang.psi.elements.AssignmentExpression;
import com.jetbrains.php.lang.psi.elements.ConcatenationExpression;
import com.jetbrains.php.lang.psi.elements.Function;
import com.jetbrains.php.lang.psi.elements.Method;
import com.jetbrains.php.lang.psi.elements.MethodReference;
import com.jetbrains.php.lang.psi.elements.ParameterList;
import com.jetbrains.php.lang.psi.elements.ParenthesizedExpression;
import com.jetbrains.php.lang.psi.elements.PhpClass;
import com.jetbrains.php.lang.psi.elements.Statement;
import com.jetbrains.php.lang.psi.elements.StringLiteralExpression;
import com.jetbrains.php.lang.psi.elements.Variable;

import java.util.ArrayDeque;
import java.util.ArrayList;
import java.util.Comparator;
import java.util.Deque;
import java.util.HashSet;
import java.util.List;
import java.util.Locale;
import java.util.Set;

/** Finds the query builder call around a string, and every call made on the same query. */
final class QueryCalls {

    static final Set<String> QUERY_METHODS = Set.of(
        "select", "from", "where", "andwhere", "orwhere", "wherein", "wherenotin", "having",
        "join", "innerjoin", "leftjoin", "rightjoin", "outerjoin", "order", "group",
        "update", "set", "insert", "columns", "values", "delete");

    /** Methods of the driver whose string arguments are SQL identifiers. */
    static final Set<String> NAME_METHODS = Set.of("quotename", "qn");

    private static final Set<String> FACTORY_METHODS = Set.of("createquery", "getquery");

    private static final Set<String> QUERY_CLASSES = Set.of(
        "\\Joomla\\Database\\DatabaseQuery", "\\Joomla\\Database\\QueryInterface", "\\JDatabaseQuery");

    private QueryCalls() {
    }

    static String name(MethodReference call) {
        String name = call.getName();

        return name == null ? "" : name.toLowerCase(Locale.ROOT);
    }

    /** The query builder call whose argument holds the literal, or null. */
    static MethodReference enclosingQueryCall(StringLiteralExpression literal) {
        PsiElement element = literal;

        while (true) {
            PsiElement parent = element.getParent();

            if (parent == null || parent instanceof PsiFile || parent instanceof Statement) {
                return null;
            }

            if (parent instanceof ParameterList && parent.getParent() instanceof MethodReference call) {
                String name = name(call);

                if (QUERY_METHODS.contains(name)) {
                    return isQueryCall(call) ? call : null;
                }

                if (!NAME_METHODS.contains(name)) {
                    return null;
                }

                element = call;
                continue;
            }

            boolean passThrough = parent instanceof ArrayCreationExpression
                || parent instanceof ArrayHashElement
                || parent.getParent() instanceof ArrayCreationExpression
                || parent instanceof ParenthesizedExpression
                || parent instanceof ConcatenationExpression;

            if (!passThrough) {
                return null;
            }

            element = parent;
        }
    }

    /** A call of a query method, made on a query: by its resolved class or by where the query comes from. */
    static boolean isQueryCall(MethodReference call) {
        if (!QUERY_METHODS.contains(name(call))) {
            return false;
        }

        for (ResolveResult result : call.multiResolve(false)) {
            if (result.getElement() instanceof Method method && isQueryClass(method.getContainingClass())) {
                return true;
            }
        }

        // The type is unknown (Factory::getContainer()->get() is mixed): a query made by createQuery() or getQuery().
        return comesFromFactory(call);
    }

    private static boolean isQueryClass(PhpClass start) {
        Deque<PhpClass> todo = new ArrayDeque<>();
        Set<String> seen = new HashSet<>();

        if (start != null) {
            todo.add(start);
        }

        while (!todo.isEmpty()) {
            PhpClass phpClass = todo.poll();

            if (!seen.add(phpClass.getFQN())) {
                continue;
            }

            if (QUERY_CLASSES.contains(phpClass.getFQN())) {
                return true;
            }

            if (phpClass.getSuperClass() != null) {
                todo.add(phpClass.getSuperClass());
            }

            for (PhpClass anInterface : phpClass.getImplementedInterfaces()) {
                todo.add(anInterface);
            }
        }

        return false;
    }

    /** The outermost call of a fluent chain: from in $query->select()->from(). */
    static PsiElement chainTop(PsiElement element) {
        PsiElement current = element;

        while (current.getParent() instanceof MethodReference parent && parent.getClassReference() == current) {
            current = parent;
        }

        return current;
    }

    /** The calls of a chain in source order. */
    private static List<MethodReference> chainCalls(PsiElement top) {
        List<MethodReference> calls = new ArrayList<>();
        PsiElement current = top;

        while (current instanceof MethodReference call) {
            calls.addFirst(call);
            current = call.getClassReference();
        }

        return calls;
    }

    private static PsiElement chainRoot(PsiElement top) {
        PsiElement current = top;

        while (current instanceof MethodReference call) {
            current = call.getClassReference();
        }

        return current;
    }

    private static boolean chainHasFactory(PsiElement top) {
        for (MethodReference call : chainCalls(top)) {
            if (FACTORY_METHODS.contains(name(call))) {
                return true;
            }
        }

        return false;
    }

    /** The variable the query lives in: $query in $query->from() or in $query = $db->createQuery()->select(). */
    private static String queryVariable(PsiElement top) {
        if (chainRoot(top) instanceof Variable variable && !"this".equals(variable.getName())) {
            return variable.getName();
        }

        if (top.getParent() instanceof AssignmentExpression assignment
            && assignment.getValue() == top
            && assignment.getVariable() instanceof Variable variable) {
            return variable.getName();
        }

        return null;
    }

    private static PsiElement scope(PsiElement element) {
        Function function = PsiTreeUtil.getParentOfType(element, Function.class);

        return function != null ? function : element.getContainingFile();
    }

    /** The assignments that start a new query in the variable, in source order. */
    private static List<AssignmentExpression> queryAssignments(PsiElement scope, String variableName) {
        List<AssignmentExpression> found = new ArrayList<>();

        for (AssignmentExpression assignment : PsiTreeUtil.findChildrenOfType(scope, AssignmentExpression.class)) {
            if (assignment.getVariable() instanceof Variable variable
                && variableName.equals(variable.getName())
                && assignment.getValue() != null
                && !variableName.equals(queryVariableOfRoot(assignment.getValue()))) {
                found.add(assignment);
            }
        }

        found.sort(Comparator.comparingInt(PsiElement::getTextOffset));

        return found;
    }

    private static String queryVariableOfRoot(PsiElement value) {
        return chainRoot(value) instanceof Variable variable ? variable.getName() : null;
    }

    private static boolean comesFromFactory(MethodReference call) {
        PsiElement top = chainTop(call);

        if (chainHasFactory(top)) {
            return true;
        }

        String variableName = queryVariable(top);

        if (variableName == null) {
            return false;
        }

        AssignmentExpression start = null;

        for (AssignmentExpression assignment : queryAssignments(scope(call), variableName)) {
            if (assignment.getTextOffset() <= top.getTextOffset()) {
                start = assignment;
            }
        }

        return start != null && chainHasFactory(start.getValue());
    }

    /** Every query method call made on the same query as the given call, in source order. */
    static List<MethodReference> sameQuery(MethodReference call) {
        PsiElement top = chainTop(call);
        String variableName = queryVariable(top);

        if (variableName == null) {
            return queryMethodsOf(chainCalls(top));
        }

        PsiElement scope = scope(call);
        Function function = scope instanceof Function f ? f : null;
        int at = top.getTextOffset();
        int start = Integer.MIN_VALUE;
        int end = Integer.MAX_VALUE;

        for (AssignmentExpression assignment : queryAssignments(scope, variableName)) {
            int offset = assignment.getTextOffset();

            if (offset <= at) {
                start = offset;
            } else if (offset < end) {
                end = offset;
            }
        }

        List<PsiElement> tops = new ArrayList<>();

        for (MethodReference candidate : PsiTreeUtil.findChildrenOfType(scope, MethodReference.class)) {
            int offset = candidate.getTextOffset();

            if (offset < start || offset >= end
                || chainTop(candidate) != candidate
                || PsiTreeUtil.getParentOfType(candidate, Function.class) != function
                || !variableName.equals(queryVariable(candidate))) {
                continue;
            }

            tops.add(candidate);
        }

        tops.sort(Comparator.comparingInt(PsiElement::getTextOffset));

        List<MethodReference> calls = new ArrayList<>();

        for (PsiElement each : tops) {
            calls.addAll(queryMethodsOf(chainCalls(each)));
        }

        return calls;
    }

    private static List<MethodReference> queryMethodsOf(List<MethodReference> calls) {
        List<MethodReference> result = new ArrayList<>();

        for (MethodReference call : calls) {
            if (QUERY_METHODS.contains(name(call))) {
                result.add(call);
            }
        }

        return result;
    }
}
